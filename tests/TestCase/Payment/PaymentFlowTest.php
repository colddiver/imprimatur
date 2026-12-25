<?php
declare(strict_types=1);

namespace App\Test\TestCase\Payment;

use App\Payment\CheckoutService;
use App\Payment\PaymentException;
use App\Payment\PriceCatalog;
use App\Payment\StripeClient;
use App\Payment\StripeSignature;
use App\Service\CheckRunner;
use App\Service\SettingsService;
use App\Test\TestCase\AdminSessionTrait;
use App\Test\TestCase\ContentTestCase;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Http\TestSuite\HttpClientTrait;
use Cake\I18n\DateTime;
use Cake\I18n\I18n;
use Cake\TestSuite\IntegrationTestTrait;
use Psr\Http\Message\RequestInterface;

/**
 * A payment from end to end, over HTTP: the button on a live page, the Checkout Session sent to
 * Stripe, the way back, and the webhook filling the ledger. Plus everything that is refused.
 */
class PaymentFlowTest extends ContentTestCase
{
    use AdminSessionTrait;
    use HttpClientTrait;
    use IntegrationTestTrait;

    protected const TABLES = [
        'ChangesetItems', 'Changesets', 'Publishes', 'Redirects', 'Revisions', 'Nodes',
        'MediaVersions', 'MediaAssets', 'MenuRevisions', 'Menus', 'Settings',
        'PaymentPrices', 'Payments', 'AuditLog',
    ];

    private const SECRET = 'whsec_test';

    /**
     * @var list<array<string, mixed>>
     */
    private array $sessions = [];

    /**
     * @var list<string>
     */
    private array $telegram = [];

    private int $page;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
        Configure::write('Imprimatur.stripe', ['secretKey' => 'sk_test_abc', 'webhookSecret' => self::SECRET, 'checkoutLimit' => 10]);
        Configure::write('Imprimatur.telegram', ['token' => '123:secret', 'chatId' => '42']);
        Cache::clear(CheckoutService::RATE_CACHE);
        (new SettingsService())->set('payments_enabled', '1');

        $this->sessions = [];
        $this->telegram = [];
        $this->mockClientPost(
            'https://api.telegram.org/bot123:secret/sendMessage',
            $this->newClientResponse(200, ['Content-Type: application/json'], '{"ok":true}'),
            ['match' => function (RequestInterface $request): bool {
                $this->telegram[] = (string)(json_decode((string)$request->getBody(), true)['text'] ?? '');

                return true;
            }],
        );

        $prices = FactoryLocator::get('Table')->get('PaymentPrices');
        foreach ([['tip', 'price_Tip', null, null], ['monthly', 'price_Monthly', 500, 'month']] as [$key, $id, $amount, $interval]) {
            $prices->saveOrFail($prices->newEntity([
                'price_key' => $key, 'stripe_price_id' => $id, 'product_name' => 'Support', 'currency' => 'cad',
                'unit_amount' => $amount, 'recurring_interval' => $interval, 'recurring_count' => $interval ? 1 : null,
                'active' => true, 'livemode' => false, 'checked' => DateTime::now(),
            ], ['accessibleFields' => ['*' => true]]));
        }

        $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Support', null, $this->author)->get('id');
        $this->page = (int)$this->changesets->savePage($cs, null, [
            'title' => 'Support', 'slug' => 'support', 'meta_description' => 'Support us',
            'body' => "Thanks for considering it.\n\n::payment[Leave a tip]{price=\"tip\" for=\"tip\"}\n\n::payment[Give monthly]{price=\"monthly\" for=\"donation\"}\n",
        ], $this->author)['node_id'];
        $this->publisher->publish($cs, null);
    }

    private function stripeAnswers(int $status = 200, string $url = 'https://checkout.stripe.com/c/pay/cs_test_1'): void
    {
        $body = $status === 200 ? json_encode(['id' => 'cs_test_1', 'url' => $url]) : '{"error":{"message":"No such price: price_Tip"}}';
        $this->mockClientPost(
            'https://api.stripe.com/v1/checkout/sessions',
            $this->newClientResponse($status, ['Content-Type: application/json'], (string)$body),
            ['match' => function (RequestInterface $request): bool {
                parse_str((string)$request->getBody(), $params);
                $this->sessions[] = $params + ['__auth' => $request->getHeaderLine('Authorization')];

                return true;
            }],
        );
    }

    /**
     * @param array<string, string> $headers
     */
    private function door(string $door = 'public', array $headers = [], string $ip = '203.0.113.5'): void
    {
        $this->_request = [];
        $this->configRequest([
            'environment' => [
                'IMPRIMATUR_DOOR' => $door,
                'REMOTE_ADDR' => $door === 'admin' ? '192.168.50.20' : $ip,
                'HTTP_HOST' => $door === 'admin' ? 'admin.example.test' : 'www.example.test',
            ],
            'headers' => $headers,
        ]);
    }

    /**
     * @param array<string, mixed> $object
     */
    private function event(string $type, array $object, ?string $secret = self::SECRET): void
    {
        $payload = (string)json_encode(['id' => 'evt_' . bin2hex(random_bytes(4)), 'type' => $type, 'data' => ['object' => $object]]);
        $this->door('public', $secret === null ? [] : ['Stripe-Signature' => StripeSignature::header($payload, $secret)], '54.187.174.169');
        $this->configRequest(['input' => $payload, 'headers' => ['Content-Type' => 'application/json']
            + ($secret === null ? [] : ['Stripe-Signature' => StripeSignature::header($payload, $secret)])]);
        $this->post('/_stripe/webhook');
    }

    /**
     * @return array<string, mixed>
     */
    private function checkoutSession(string $id = 'cs_test_1', string $status = 'paid', string $mode = 'payment', string $key = 'tip'): array
    {
        return [
            'id' => $id, 'object' => 'checkout.session', 'mode' => $mode, 'payment_status' => $status,
            'amount_total' => 1500, 'currency' => 'cad', 'livemode' => false,
            'payment_intent' => $mode === 'payment' ? 'pi_' . $id : null,
            'subscription' => $mode === 'subscription' ? 'sub_' . $id : null,
            'metadata' => CheckoutService::metadata($key, $this->page, $key === 'tip' ? 'tip' : 'donation'),
        ];
    }

    public function testThePublishedPageHasTheButtons(): void
    {
        $this->door();
        $this->get('/support/');
        $this->assertResponseOk();
        $this->assertResponseContains('action="/_pay"');
        $this->assertResponseContains('name="price" value="tip"');
        $this->assertResponseContains('You choose the amount');
        $this->assertResponseContains('CA$5 a month');
    }

    public function testTheButtonOpensStripesPaymentPage(): void
    {
        $this->stripeAnswers();
        $this->door('public', ['Origin' => 'https://www.example.test']);
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
        $this->assertResponseCode(303);
        $this->assertHeader('Location', 'https://checkout.stripe.com/c/pay/cs_test_1');
        $this->assertHeader('Cache-Control', 'no-store');

        $sent = $this->sessions[0];
        $this->assertSame('Bearer sk_test_abc', $sent['__auth']);
        $this->assertSame('payment', $sent['mode']);
        $this->assertSame('pay', $sent['submit_type'], 'a tip: Stripe\'s button says Pay');
        $this->assertSame([['price' => 'price_Tip', 'quantity' => '1']], $sent['line_items']);
        $this->assertSame('https://www.example.test/_pay/thanks/' . $this->page . '/tip', $sent['success_url']);
        $this->assertSame('https://www.example.test/support/', $sent['cancel_url']);
        $metadata = ['imprimatur_site' => 'www.example.test', 'price_key' => 'tip', 'page_id' => (string)$this->page, 'for' => 'tip'];
        $this->assertSame($metadata, $sent['metadata']);
        $this->assertSame($metadata, $sent['payment_intent_data']['metadata']);
    }

    public function testAMonthlyPriceStartsASubscription(): void
    {
        $this->stripeAnswers();
        $this->door();
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'monthly']);
        $this->assertResponseCode(303);
        $this->assertSame('subscription', $this->sessions[0]['mode']);
        $this->assertArrayNotHasKey('submit_type', $this->sessions[0], 'Stripe refuses submit_type on subscriptions');
        $this->assertSame('monthly', $this->sessions[0]['subscription_data']['metadata']['price_key']);
        $this->assertSame('donation', $this->sessions[0]['subscription_data']['metadata']['for']);
    }

    public function testWhatAPaymentIsForComesFromThePage(): void
    {
        // The same price as a donation on another page; the first button for a key decides.
        $cs = (int)$this->changesets->create('Give', null, $this->author)->get('id');
        $give = (int)$this->changesets->savePage($cs, null, [
            'title' => 'Give', 'slug' => 'give', 'meta_description' => 'Give',
            'body' => "::payment[Give]{price=\"tip\" for=\"donation\"}\n\n::payment[Again]{price=\"tip\" for=\"other\"}\n",
        ], $this->author)['node_id'];
        $this->publisher->publish($cs, null);

        $this->stripeAnswers();
        $this->door();
        $this->post('/_pay', ['page' => (string)$give, 'price' => 'tip', 'for' => 'forged']);
        $this->assertResponseCode(303);
        $this->assertSame('donate', $this->sessions[0]['submit_type'], 'a donation: Stripe\'s button says Donate');
        $this->assertSame('donation', $this->sessions[0]['metadata']['for'], 'from the page, never from the form');

        $this->door();
        $this->get('/_pay/thanks/' . $give . '/tip');
        $this->assertResponseContains('Thank you for your donation!');
    }

    public function testAFrenchPagesButtonSpeaksFrench(): void
    {
        (new SettingsService())->set('languages', 'en, fr');
        $cs = (int)$this->changesets->create('FR', null, $this->author)->get('id');
        $page = (string)$this->changesets->savePage($cs, null, [
            'title' => 'Soutien', 'slug' => 'soutien', 'translation_of' => $this->page, 'language' => 'fr', 'meta_description' => 'x',
            'body' => "::payment[Donner]{price=\"tip\" for=\"don\"}\n\n::payment[Chaque mois]{price=\"monthly\" for=\"don\"}\n",
        ], $this->author)['node_id'];
        $this->publisher->publish($cs, null);

        $this->door();
        $this->get('/fr/soutien/');
        $this->assertResponseContains('Montant au choix');
        $this->assertResponseRegExp('~5\s\$\s?CA par mois~u');
        $this->door();
        $this->get("/_pay/thanks/$page/tip");
        $this->assertResponseContains("Merci pour votre don\u{a0}!");

        $this->stripeAnswers();
        $this->door();
        $this->post('/_pay', ['page' => $page, 'price' => 'tip']);
        $this->assertSame('donate', $this->sessions[0]['submit_type']);
        $this->door('public', ['Origin' => 'https://evil.example.com']);
        $this->post('/_pay', ['page' => $page, 'price' => 'tip']);
        $this->assertResponseCode(403);
        $this->assertResponseContains('Le paiement n’a pas commencé');
        $this->assertSame('en_US', I18n::getLocale());
    }

    public function testOnlyAButtonOnALivePageCanBeUsed(): void
    {
        $this->stripeAnswers();
        $refused = [
            'key not on the page' => ['page' => (string)$this->page, 'price' => 'other'],
            'page without the button' => ['page' => '1', 'price' => 'tip'],
            'no such page' => ['page' => '999', 'price' => 'tip'],
            'not a page id' => ['page' => '1 OR 1', 'price' => 'tip'],
            'an amount instead' => ['page' => (string)$this->page, 'amount' => '1'],
        ];
        foreach ($refused as $why => $data) {
            $this->door();
            $this->post('/_pay', $data);
            $this->assertResponseCode(404, $why);
        }
        $this->assertSame([], $this->sessions, 'nothing reached Stripe');
    }

    public function testAButtonOnAnotherSiteIsRefused(): void
    {
        $this->stripeAnswers();
        $this->door('public', ['Origin' => 'https://evil.example']);
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
        $this->assertResponseCode(403);
        $this->assertResponseContains('must be used from this site');
        $this->assertSame([], $this->sessions);
    }

    public function testAPriceRemovedFromStripeOrTheListFailsKindly(): void
    {
        $this->stripeAnswers(400);
        $this->door();
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
        $this->assertResponseCode(503);
        $this->assertResponseContains('couldn&#039;t start right now');
        $this->assertResponseNotContains('price_Tip', 'Stripe\'s words stay in the log');

        // Turned off in Stripe and read again: the live button no longer reaches Stripe.
        $prices = FactoryLocator::get('Table')->get('PaymentPrices');
        $prices->updateAll(['active' => false], ['price_key' => 'tip']);
        $this->sessions = [];
        $this->door();
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
        $this->assertResponseCode(503);
        $this->assertSame([], $this->sessions);
    }

    public function testTooManyTriesFromOneAddressAreRefused(): void
    {
        $this->stripeAnswers();
        Configure::write('Imprimatur.stripe.checkoutLimit', 2);
        foreach ([303, 303, 429] as $expected) {
            $this->door();
            $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
            $this->assertResponseCode($expected);
        }
        $this->door('public', [], '203.0.113.99');
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
        $this->assertResponseCode(303, 'another address isn\'t affected');
    }

    public function testThanksAfterPaying(): void
    {
        $this->door();
        $this->get('/_pay/thanks/' . $this->page . '/tip');
        $this->assertResponseOk();
        $this->assertResponseContains('Thank you for your tip!');
        $this->assertHeader('X-Robots-Tag', 'noindex');
        // Only that button says thanks; the other is still there.
        $this->assertResponseContains('name="price" value="monthly"');
        $this->assertResponseNotContains('name="price" value="tip"');

        $this->door();
        $this->get('/_pay/thanks/' . $this->page . '/nope');
        $this->assertResponseCode(404);
    }

    public function testThePaymentIsRecordedOnceAndAnnounced(): void
    {
        $this->event('checkout.session.completed', $this->checkoutSession());
        $this->assertResponseOk();
        $this->assertResponseContains('recorded: paid');
        $this->event('checkout.session.completed', $this->checkoutSession());
        $this->assertResponseContains('already recorded');

        $payments = FactoryLocator::get('Table')->get('Payments')->find()->all()->toList();
        $this->assertCount(1, $payments);
        $this->assertSame('paid', $payments[0]->get('status'));
        $this->assertSame(1500, $payments[0]->get('amount'));
        $this->assertSame('tip', $payments[0]->get('price_key'));
        $this->assertSame($this->page, $payments[0]->get('page_id'));
        $this->assertSame('pi_cs_test_1', $payments[0]->get('payment_intent_id'));
        $this->assertSame('tip', $payments[0]->get('purpose'));
        $this->assertSame(['New tip: CA$15 (tip), a test payment.' . "\n" . 'See Payments: https://admin.example.test/admin/payments'], $this->telegram);
        $this->assertNotSame('', (new SettingsService())->get('stripe_webhook_ok'));
    }

    public function testABankPaymentIsPendingUntilItClears(): void
    {
        $this->event('checkout.session.completed', $this->checkoutSession('cs_bank', 'unpaid'));
        $this->assertResponseContains('recorded: pending');
        $this->assertSame([], $this->telegram, 'nothing to celebrate yet');
        $this->event('checkout.session.async_payment_succeeded', $this->checkoutSession('cs_bank'));
        $this->assertResponseContains('updated: paid');
        $this->assertCount(1, $this->telegram);
        $this->event('checkout.session.async_payment_succeeded', $this->checkoutSession('cs_bank'));
        $this->assertResponseContains('already paid');

        $this->event('checkout.session.async_payment_failed', $this->checkoutSession('cs_other', 'unpaid'));
        $this->assertResponseContains('updated: failed');
        $statuses = FactoryLocator::get('Table')->get('Payments')->find('list', keyField: 'stripe_id', valueField: 'status')->toArray();
        $this->assertSame(['cs_bank' => 'paid', 'cs_other' => 'failed'], $statuses);
    }

    public function testMonthlyRenewalsAndRefundsAreRecorded(): void
    {
        $this->event('checkout.session.completed', $this->checkoutSession('cs_sub', 'paid', 'subscription', 'monthly'));
        $invoice = [
            'id' => 'in_2', 'object' => 'invoice', 'billing_reason' => 'subscription_cycle', 'amount_paid' => 500,
            'currency' => 'cad', 'livemode' => false,
            'parent' => ['subscription_details' => ['subscription' => 'sub_cs_sub', 'metadata' => CheckoutService::metadata('monthly', $this->page, 'donation')]],
        ];
        $this->event('invoice.paid', $invoice);
        $this->assertResponseContains('recorded: renewal');
        $this->event('invoice.paid', ['id' => 'in_1', 'billing_reason' => 'subscription_create'] + $invoice);
        $this->assertResponseContains('not a renewal', 'the first invoice is the Checkout Session\'s');

        $this->event('checkout.session.completed', $this->checkoutSession('cs_once'));
        $this->event('charge.refunded', ['object' => 'charge', 'payment_intent' => 'pi_cs_once', 'amount' => 1500, 'amount_refunded' => 500]);
        $this->assertResponseContains('updated: partly_refunded');
        $this->event('charge.refunded', ['object' => 'charge', 'payment_intent' => 'pi_cs_once', 'amount' => 1500, 'amount_refunded' => 1500]);
        $this->assertResponseContains('updated: refunded');

        $rows = FactoryLocator::get('Table')->get('Payments')->find()->orderBy(['id' => 'ASC'])->all()->toList();
        $this->assertSame(['checkout', 'renewal', 'checkout'], array_map(fn($r) => $r->get('kind'), $rows));
        $this->assertSame('sub_cs_sub', $rows[1]->get('subscription_id'));
        $this->assertSame('refunded', $rows[2]->get('status'));
        $this->assertSame(1500, $rows[2]->get('amount_refunded'));
        $this->assertSame('New recurring donation: CA$15 (monthly), a test payment.' . "\n" . 'See Payments: https://admin.example.test/admin/payments', $this->telegram[0]);
        $this->assertStringStartsWith('Donation renewed: CA$5 (monthly)', $this->telegram[1]);
        $this->assertSame(['donation', 'donation', 'tip'], array_map(fn($r) => $r->get('purpose'), $rows));
    }

    public function testOtherEventsOnTheAccountAreLeftAlone(): void
    {
        $other = $this->checkoutSession('cs_example-app');
        $other['metadata'] = ['imprimatur_site' => 'another.example'];
        $this->event('checkout.session.completed', $other);
        $this->assertResponseOk();
        $this->assertResponseContains('not this site');
        $this->event('checkout.session.completed', ['metadata' => []] + $this->checkoutSession('cs_none'));
        $this->assertResponseContains('not this site');
        $this->event('customer.created', ['id' => 'cus_1']);
        $this->assertResponseContains('ignored: customer.created');
        $this->event('charge.refunded', ['payment_intent' => 'pi_unknown', 'amount' => 1, 'amount_refunded' => 1]);
        $this->assertResponseContains('ignored');
        $this->assertSame(0, FactoryLocator::get('Table')->get('Payments')->find()->count());
    }

    public function testUnsignedEventsAreRefused(): void
    {
        $this->event('checkout.session.completed', $this->checkoutSession(), 'whsec_wrong');
        $this->assertResponseCode(400);
        $this->assertStringContainsString('doesn\'t match', (string)(new SettingsService())->get('stripe_webhook_refused'));
        $this->event('checkout.session.completed', $this->checkoutSession(), null);
        $this->assertResponseCode(400);
        $this->assertSame(0, FactoryLocator::get('Table')->get('Payments')->find()->count());
    }

    public function testAdminsSeeThePaymentsAndManageThePrices(): void
    {
        $this->event('checkout.session.completed', $this->checkoutSession());

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->signIn('editor');
        $this->door('admin');
        $this->get('/admin/payments');
        $this->assertResponseCode(302, 'editors don\'t see payments');

        $this->signIn('admin');
        $this->door('admin');
        $this->get('/admin/payments');
        $this->assertResponseOk();
        $this->assertResponseContains('<span class="badge text-bg-warning">test</span>: no real money moves');
        $this->assertResponseContains('https://www.example.test/_stripe/webhook');
        $this->assertResponseContains('CA$15');
        $this->assertResponseContains('https://dashboard.stripe.com/test/payments/pi_cs_test_1');
        $this->assertResponseContains('/support/');

        // Adding a price reads it from Stripe.
        $this->mockClientGet(
            'https://api.stripe.com/v1/prices/price_Big?expand%5B0%5D=product',
            $this->newClientResponse(200, ['Content-Type: application/json'], (string)json_encode([
                'id' => 'price_Big', 'active' => true, 'currency' => 'cad', 'unit_amount' => 2500, 'livemode' => false,
                'billing_scheme' => 'per_unit', 'custom_unit_amount' => null, 'recurring' => null, 'type' => 'one_time',
                'product' => ['id' => 'prod_1', 'name' => 'Big thanks', 'active' => true],
            ])),
        );
        $this->door('admin');
        $this->post('/admin/payments/add', ['key' => 'big', 'stripe_price_id' => 'price_Big']);
        $this->assertRedirect('/admin/payments');
        $this->assertFlashMessage('"big" added: Big thanks, CA$25. Pages can use ::payment[…]{price="big"}.', 'flash');
        $this->assertSame(2500, FactoryLocator::get('Table')->get('PaymentPrices')->find()->where(['price_key' => 'big'])->firstOrFail()->get('unit_amount'));

        // A key can move to another Stripe price (a new amount, or going live); pages keep it.
        $this->mockClientGet(
            'https://api.stripe.com/v1/prices/price_Ten?expand%5B0%5D=product',
            $this->newClientResponse(200, ['Content-Type: application/json'], (string)json_encode([
                'id' => 'price_Ten', 'active' => true, 'currency' => 'cad', 'unit_amount' => 1000, 'livemode' => false,
                'billing_scheme' => 'per_unit', 'custom_unit_amount' => null, 'recurring' => ['interval' => 'month', 'interval_count' => 1, 'usage_type' => 'licensed'],
                'product' => ['id' => 'prod_1', 'name' => 'Support', 'active' => true],
            ])),
        );
        $this->door('admin');
        $this->post('/admin/payments/replace', ['key' => 'monthly', 'stripe_price_id' => 'price_Ten']);
        $this->assertFlashMessage('"monthly" now charges CA$10 a month (Support).', 'flash');
        $this->assertSame('price_Ten', FactoryLocator::get('Table')->get('PaymentPrices')->find()->where(['price_key' => 'monthly'])->firstOrFail()->get('stripe_price_id'));
        $this->door();
        $this->get('/support/');
        $this->assertResponseContains('CA$10 a month');

        // A price on a live page can't be removed; an unused one can.
        $this->door('admin');
        $this->post('/admin/payments/remove', ['key' => 'tip']);
        $this->assertFlashMessage('"tip" is on /support/. Take the payment button off first.', 'flash');
        $this->door('admin');
        $this->post('/admin/payments/remove', ['key' => 'big']);
        $this->assertFlashMessage('"big" removed. No page can use it any more.', 'flash');
        $this->assertSame(['payments.price_add', 'payments.price_replace', 'payments.price_remove'], FactoryLocator::get('Table')->get('AuditLog')->find()
            ->orderBy(['id' => 'ASC'])->all()->extract('action')->toList());
    }

    public function testChecksRefuseButtonsThatCantCharge(): void
    {
        $cs = (int)$this->changesets->create('More', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $this->page, ['body' => "::payment[Give]{price=\"nope\"}\n\n::payment{price=\"tip\"}\n"], $this->author);
        $errors = fn(): array => array_column(array_filter((new CheckRunner())->run($cs), fn(array $c): bool => $c['level'] === 'error'), 'message');
        $this->assertSame(['Payment button: there is no price "nope" in Admin → Payments.'], $errors());

        Configure::write('Imprimatur.stripe.secretKey', '');
        $this->assertContains('Payment button: payments aren\'t set up on this site (STRIPE_SECRET_KEY).', $errors());
        Configure::write('Imprimatur.stripe.secretKey', 'sk_live_abc');
        $this->assertContains('Payment button: the price "tip" is a test price, and the site uses a live key.', $errors());
    }

    public function testPricesAreReadFromStripe(): void
    {
        $catalog = new PriceCatalog();
        $stripe = new StripeClient('sk_test_abc');
        $answer = function (string $id, array $price): void {
            $this->mockClientGet(
                'https://api.stripe.com/v1/prices/' . $id . '?expand%5B0%5D=product',
                $this->newClientResponse(200, ['Content-Type: application/json'], (string)json_encode($price + [
                    'id' => $id, 'active' => true, 'currency' => 'eur', 'livemode' => false, 'billing_scheme' => 'per_unit',
                    'custom_unit_amount' => null, 'recurring' => null, 'unit_amount' => null,
                    'product' => ['name' => 'Coffee', 'active' => true],
                ])),
            );
        };

        $answer('price_Any', ['custom_unit_amount' => ['minimum' => 100, 'maximum' => null, 'preset' => 500]]);
        $any = $catalog->add('Coffee ', 'price_Any', $stripe);
        $this->assertSame('coffee', $any->key, 'keys are trimmed and lower-cased');
        $this->assertSame('any amount (EUR)', $any->amountText());

        $answer('price_Year', ['unit_amount' => 3000, 'recurring' => ['interval' => 'year', 'interval_count' => 1, 'usage_type' => 'licensed']]);
        $this->assertSame('€30 a year', $catalog->add('yearly', 'price_Year', $stripe)->amountText());

        $answer('price_Gone', ['unit_amount' => 300, 'product' => ['name' => 'Old', 'active' => false]]);
        $this->assertFalse($catalog->add('old', 'price_Gone', $stripe)->active, 'an archived product can\'t be charged');

        $refused = [
            ['Bad Key!', 'price_X', 'lower-case letters'],
            ['coffee', 'price_X', 'already used'],
            ['x', 'prod_123', 'looks like price_'],
        ];
        foreach ($refused as [$key, $id, $message]) {
            try {
                $catalog->add($key, $id, $stripe);
                $this->fail("$key/$id was added");
            } catch (PaymentException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $answer('price_Tiered', ['billing_scheme' => 'tiered']);
        $this->expectExceptionMessage('Tiered and metered');
        $catalog->add('tiered', 'price_Tiered', $stripe);
    }

    public function testPaymentsCanBeTurnedOffInSettings(): void
    {
        $this->stripeAnswers();
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->signIn('admin');
        $this->door('admin');
        $this->get('/admin/settings');
        $this->assertResponseContains('id="payments_enabled" name="payments_enabled" value="1" checked');
        $this->assertResponseContains('<li class="nav-header">Visitors</li>', 'in the menu while on');
        $this->assertResponseContains('href="/admin/payments" class="nav-link"', 'in the menu while on');

        // Off: Settings saves it and the site is rebuilt without the buttons.
        $this->door('admin');
        $this->post('/admin/settings', ['site_name' => 'Example', 'site_tagline' => '', 'footer_text' => '']);
        $this->assertRedirect('/admin/settings');
        $this->assertSame('', (new SettingsService())->get('payments_enabled'));
        $this->door();
        $this->get('/support/');
        $this->assertResponseOk();
        $this->assertResponseContains('Thanks for considering it.');
        $this->assertResponseNotContains('action="/_pay"');

        // A page loaded before can't start a payment.
        $this->door();
        $this->post('/_pay', ['page' => (string)$this->page, 'price' => 'tip']);
        $this->assertResponseCode(503);
        $this->assertResponseContains('Payments aren&#039;t available right now.');
        $this->assertResponseNotContains('action="/_pay"');
        $this->assertSame([], $this->sessions);

        // The buttons stay in the pages, with a warning that doesn't block publishing.
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $this->page, ['body' => "::payment{price=\"tip\"}\n"], $this->author);
        $checks = (new CheckRunner())->run($cs);
        $this->assertSame([], array_filter($checks, fn(array $c): bool => $c['level'] === 'error'));
        $this->assertContains('Payment button: payments are turned off in Settings, so the button isn\'t shown.', array_column($checks, 'message'));

        // Past payments are still recorded.
        $this->event('invoice.paid', [
            'id' => 'in_9', 'billing_reason' => 'subscription_cycle', 'amount_paid' => 500, 'currency' => 'cad', 'livemode' => false,
            'parent' => ['subscription_details' => ['subscription' => 'sub_1', 'metadata' => CheckoutService::metadata('monthly', $this->page)]],
        ]);
        $this->assertResponseContains('recorded: renewal');

        // The admin says so; Payments leaves the menu but stays reachable from Settings.
        $this->door('admin');
        $this->get('/admin/payments');
        $this->assertResponseOk();
        $this->assertResponseContains('Payments are <strong>off</strong>');
        $this->assertResponseNotContains('href="/admin/payments">Payments</a>');
        $this->door('admin');
        $this->get('/admin/settings');
        $this->assertResponseContains('href="/admin/payments">Prices and payments</a>');
    }
}
