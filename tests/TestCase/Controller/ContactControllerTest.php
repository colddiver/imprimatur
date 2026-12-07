<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Contact\SpamGuard;
use App\Service\CheckRunner;
use App\Service\SettingsService;
use App\Test\TestCase\AdminSessionTrait;
use App\Test\TestCase\Contact\SolvesChallengesTrait;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Http\TestSuite\HttpClientTrait;
use Cake\I18n\DateTime;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Psr\Http\Message\RequestInterface;

/**
 * The contact form over HTTP: the public routes, delivery, and the admin's Messages.
 */
class ContactControllerTest extends ContentTestCase
{
    use AdminSessionTrait;
    use EmailTrait;
    use HttpClientTrait;
    use IntegrationTestTrait;
    use SolvesChallengesTrait;

    protected const TABLES = [
        'ChangesetItems', 'Changesets', 'Publishes', 'Redirects', 'Revisions', 'Nodes',
        'MediaVersions', 'MediaAssets', 'MenuRevisions', 'Menus', 'Settings',
        'ContactMessages', 'ContactAttempts', 'ContactSpentChallenges',
    ];

    /**
     * @var list<array<string, mixed>>
     */
    private array $telegram = [];

    private int $contactPage;
    private int $otherPage;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
        Configure::write('Imprimatur.contact', self::cheapGuardConfig());
        Configure::write('Imprimatur.telegram', ['token' => '123:secret', 'chatId' => '42']);
        Configure::write('Imprimatur.mail.enabled', false);

        $this->telegram = [];
        $this->mockClientPost(
            'https://api.telegram.org/bot123:secret/sendMessage',
            $this->newClientResponse(200, ['Content-Type: application/json'], '{"ok":true}'),
            ['match' => function (RequestInterface $request): bool {
                $this->telegram[] = (array)json_decode((string)$request->getBody(), true);

                return true;
            }],
        );

        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Contact', null, $this->author)->get('id');
        $this->contactPage = (int)$this->changesets->savePage($cs, null, [
            'title' => 'Contact', 'slug' => 'contact', 'meta_description' => 'Contact us',
            'body' => "Write to us.\n\n::contact-form[Send]{privacy=\"page:{$ids['apps']}\" subject=privacy}\n",
        ], $this->author)['node_id'];
        $this->publisher->publish($cs, null);
        $this->otherPage = $ids['apps'];
    }

    private function door(string $door = 'public', array $headers = []): void
    {
        $this->_request = [];
        $this->configRequest([
            'environment' => [
                'IMPRIMATUR_DOOR' => $door,
                'REMOTE_ADDR' => '192.168.50.20',
                'HTTP_HOST' => $door === 'admin' ? 'admin.example.test' : 'www.example.test',
            ],
            'headers' => $headers,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $changes = []): array
    {
        return $changes + [
            'page' => (string)$this->contactPage,
            'name' => 'Ada Lovelace',
            'email' => 'ada@example.com',
            'subject' => 'privacy',
            'message' => 'Please delete the data you hold about me.',
            'website' => '',
            'altcha' => $this->payload(new SpamGuard()),
        ];
    }

    private function send(array $form, array $headers = ['Origin' => 'https://www.example.test']): void
    {
        $this->door('public', $headers);
        $this->post('/_contact', $form);
    }

    private function messages(): int
    {
        return FactoryLocator::get('Table')->get('ContactMessages')->find()->count();
    }

    public function testThePageShowsTheFormWithItsSpamCheck(): void
    {
        $this->door();
        $this->get('/contact/');
        $this->assertResponseOk();
        $this->assertResponseContains('action="/_contact"');
        $this->assertResponseContains('<input type="hidden" name="page" value="' . $this->contactPage . '">');
        $this->assertResponseContains('<altcha-widget challenge="/_contact/challenge"');
        $this->assertResponseContains('src="/js/site/contact.js"');
        $this->assertResponseContains('<noscript>');
        $this->assertResponseContains('<label class="form-label" for="contact-email">Email</label>');
        $this->assertResponseContains('<option value="privacy" selected>');
        $this->assertResponseContains('<a href="/apps/">privacy policy</a>');
        $this->assertResponseContains('delete it after 90 days');
        $this->assertResponseNotContains('_csrfToken', 'the cached page carries no session token');
        $this->assertCookieNotSet('csrfToken', 'the public door sets no cookie');
    }

    public function testChallengeEndpoint(): void
    {
        $this->door();
        $this->get('/_contact/challenge');
        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertCookieNotSet('csrfToken');
        $challenge = json_decode((string)$this->_response->getBody(), true);
        $this->assertSame('PBKDF2/SHA-256', $challenge['parameters']['algorithm']);
        $this->assertArrayHasKey('signature', $challenge);
    }

    public function testAMessageIsSavedAnnouncedAndThanked(): void
    {
        $this->send($this->form());
        $this->assertResponseCode(303);
        $this->assertHeader('Location', '/_contact/sent/' . $this->contactPage);

        $message = FactoryLocator::get('Table')->get('ContactMessages')->find()->firstOrFail();
        $this->assertSame('ada@example.com', $message->get('email'));
        $this->assertSame('privacy', $message->get('subject'));
        $this->assertSame($this->contactPage, $message->get('page_id'));

        $this->assertCount(1, $this->telegram);
        $this->assertStringContainsString('Privacy request', $this->telegram[0]['text']);
        $this->assertStringContainsString('https://admin.example.test/admin/messages/' . $message->get('id'), $this->telegram[0]['text']);
        $this->assertStringNotContainsString('ada@example.com', $this->telegram[0]['text'], 'no personal data on Telegram');
        $this->assertNoMailSent('no email without SMTP_URL');

        $this->door();
        $this->get('/_contact/sent/' . $this->contactPage);
        $this->assertResponseOk();
        $this->assertResponseContains('Thank you, your message was sent.');
        $this->assertResponseNotContains('ada@example.com');
        $this->assertResponseNotContains('action="/_contact"');
        $this->assertHeader('X-Robots-Tag', 'noindex');
    }

    public function testEmailedToTheConfiguredAddressWhenMailIsOn(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        (new SettingsService())->set('contact_email', 'owner@example.test');
        $this->send($this->form(['message' => "Hello <b>there</b>,\nplease answer."]));
        $this->assertResponseCode(303);
        $this->assertMailCount(1);
        $this->assertMailSentTo('owner@example.test');
        $this->assertMailContains('Hello <b>there</b>,');
        $this->assertMailSubjectContains('Privacy request');

        $this->door();
        $this->get('/contact/');
        $this->assertResponseNotContains('owner@example.test', 'the recipient is never on the page');
    }

    public function testMessagesGoOnlyWhereSettingsSay(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        $settings = new SettingsService();
        $settings->set('contact_email', 'owner@example.test');
        $settings->set('notify_message', 'telegram');
        $this->send($this->form());
        $this->assertResponseCode(303);
        $this->assertNoMailSent();
        $this->assertCount(1, $this->telegram);

        (new SettingsService())->set('notify_message', 'email');
        $this->telegram = [];
        $this->send($this->form(['email' => 'grace@example.com']));
        $this->assertResponseCode(303);
        $this->assertMailCount(1);
        $this->assertSame([], $this->telegram);

        (new SettingsService())->set('notify_message', '');
        $this->send($this->form(['email' => 'linus@example.com']));
        $this->assertResponseCode(303);
        $this->assertMailCount(1, 'off: no new email');
        $this->assertSame([], $this->telegram);
        $this->assertSame(3, $this->messages(), 'every message is still saved');
    }

    public function testInvalidFieldsComeBackWithErrorsAndTheTextKept(): void
    {
        $this->send($this->form(['email' => 'nope', 'message' => '<script>x</script> hi there']));
        $this->assertResponseCode(422);
        $this->assertResponseContains('Enter a valid email address');
        $this->assertResponseContains('aria-invalid="true" aria-describedby="contact-email-error"');
        $this->assertResponseContains('&lt;script&gt;x&lt;/script&gt; hi there');
        $this->assertResponseNotContains('<script>x</script>');
        $this->assertResponseContains('<a class="alert-link" href="#contact-email">Email</a>');
        $this->assertHeader('Cache-Control', 'no-store');
        $this->assertSame(0, $this->messages());
    }

    public function testWithoutTheSpamCheckNothingIsSent(): void
    {
        $this->send($this->form(['altcha' => '']));
        $this->assertResponseCode(422);
        $this->assertResponseContains('It needs JavaScript');
        $this->assertResponseContains('Please delete the data you hold about me.', 'what was typed is kept');
        $this->assertSame(0, $this->messages());
        $this->assertCount(0, $this->telegram);
    }

    public function testASolutionCanBeUsedOnce(): void
    {
        $form = $this->form();
        $this->send($form);
        $this->assertResponseCode(303);
        $this->send($form);
        $this->assertResponseCode(422);
        $this->assertSame(1, $this->messages());
    }

    public function testTooFastIsRefused(): void
    {
        $this->send($this->form(['altcha' => $this->payload(new SpamGuard(), 0)]));
        $this->assertResponseCode(422);
        $this->assertResponseContains('quicker than a person');
        $this->assertSame(0, $this->messages());
    }

    public function testTheHoneypotLooksLikeSuccessButKeepsNothing(): void
    {
        $this->send($this->form(['website' => 'https://cheap-pills.example']));
        $this->assertResponseCode(303);
        $this->assertHeader('Location', '/_contact/sent/' . $this->contactPage);
        $this->assertSame(0, $this->messages());
        $this->assertCount(0, $this->telegram);
    }

    public function testRateLimitedPerAddress(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->send($this->form(['email' => '']));
            $this->assertResponseCode(422);
        }
        $this->send($this->form());
        $this->assertResponseCode(429);
        $this->assertResponseContains('Too many messages');
        $this->assertSame(0, $this->messages());
        $stored = FactoryLocator::get('Table')->get('ContactAttempts')->find()->all()->extract('client')->toList();
        $this->assertNotContains('192.168.50.20', $stored);
    }

    public function testAPostFromAnotherSiteIsRefused(): void
    {
        $this->send($this->form(), ['Origin' => 'https://evil.example']);
        $this->assertResponseCode(403);
        $this->send($this->form(), ['Referer' => 'https://evil.example/form.html']);
        $this->assertResponseCode(403);
        $this->assertSame(0, $this->messages());

        $this->send($this->form(), ['Referer' => 'https://www.example.test/contact/']);
        $this->assertResponseCode(303);
    }

    public function testOnlyPagesWithAFormAcceptMessages(): void
    {
        $this->send($this->form(['page' => (string)$this->otherPage]));
        $this->assertResponseCode(404);
        $this->send($this->form(['page' => '999999']));
        $this->assertResponseCode(404);
        $this->send($this->form(['page' => ['1']]));
        $this->assertResponseCode(404);
        $this->door();
        $this->get('/_contact/sent/' . $this->otherPage);
        $this->assertResponseCode(404);
        $this->door();
        $this->get('/_contact');
        $this->assertResponseCode(404);
    }

    public function testAPreviewShowsTheFormDisabled(): void
    {
        $this->signIn('editor');
        $this->door('admin');
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $this->contactPage, ['body' => "::contact-form{privacy=\"page:{$this->otherPage}\"}\n"], $this->author);
        $this->get('/admin/preview/' . $cs . '/contact/');
        $this->assertResponseOk();
        $this->assertResponseContains('<fieldset disabled>');
        $this->assertResponseNotContains('/js/site/contact.js');
    }

    public function testTwoFormsOnAPageIsAnError(): void
    {
        $cs = (int)$this->changesets->create('Twice', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $this->contactPage, [
            'body' => "::contact-form{privacy=\"page:{$this->otherPage}\"}\n\n::contact-form{privacy=\"page:{$this->otherPage}\"}\n",
        ], $this->author);
        $checks = (new CheckRunner())->run($cs);
        $this->assertContains(
            'Component "contact-form" can appear only once on a page.',
            array_column(array_filter($checks, fn(array $c): bool => $c['level'] === 'error'), 'message'),
        );
    }

    public function testAdminInbox(): void
    {
        $this->send($this->form(['message' => 'First <em>message</em> here.']));
        $id = (int)FactoryLocator::get('Table')->get('ContactMessages')->find()->firstOrFail()->get('id');

        $this->signIn('editor');
        $this->door('admin');
        $this->get('/admin/messages');
        $this->assertResponseCode(302, 'editors don\'t see messages');

        $this->signIn('admin');
        $this->door('admin');
        $this->get('/admin/messages');
        $this->assertResponseOk();
        $this->assertResponseContains('First &lt;em&gt;message&lt;/em&gt; here.');

        $this->door('admin');
        $this->get('/admin/messages/' . $id);
        $this->assertResponseOk();
        $this->assertResponseContains('ada@example.com');

        $this->enableCsrfToken();
        $this->door('admin');
        $this->post('/admin/messages/' . $id . '/handle');
        $this->assertRedirect('/admin/messages');
        $this->assertNotNull(FactoryLocator::get('Table')->get('ContactMessages')->get($id)->get('handled'));

        $this->door('admin');
        $this->get('/admin/messages');
        $this->assertResponseContains('Nothing to handle.');
        $this->door('admin');
        $this->get('/admin/messages?show=all');
        $this->assertResponseContains('handled');

        $this->enableCsrfToken();
        $this->door('admin');
        $this->post('/admin/messages/' . $id . '/delete');
        $this->assertRedirect('/admin/messages');
        $this->assertSame(0, $this->messages());
    }

    public function testMessagesAreDeletedAfterTheRetentionPeriod(): void
    {
        (new SettingsService())->set('contact_retention_days', '30');
        $table = FactoryLocator::get('Table')->get('ContactMessages');
        foreach ([31, 29] as $age) {
            $table->saveOrFail($table->newEntity([
                'email' => "a$age@example.com", 'subject' => 'general', 'message' => 'Old message text.',
                'created' => DateTime::now()->subDays($age),
            ]));
        }
        $this->signIn('admin');
        $this->door('admin');
        $this->get('/admin/messages?show=all');
        $this->assertResponseOk();
        $this->assertSame(['a29@example.com'], $table->find()->all()->extract('email')->toList());
    }

    public function testSettingsKeepTheRecipientAndRetention(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        $this->signIn('admin');
        $this->enableCsrfToken();
        $this->door('admin');
        $this->post('/admin/settings', [
            'site_name' => 'Site', 'contact_email' => 'owner@example.test', 'contact_retention_days' => '60',
        ]);
        $this->assertRedirect('/admin/settings');
        $settings = new SettingsService();
        $this->assertSame('owner@example.test', $settings->get('contact_email'));
        $this->assertSame('60', $settings->get('contact_retention_days'));

        $this->enableCsrfToken();
        $this->door('admin');
        $this->post('/admin/settings', ['site_name' => 'Site', 'contact_email' => 'not an address']);
        $this->assertSame('owner@example.test', (new SettingsService())->get('contact_email'));
    }

    public function testSettingsChooseWhereEachNotificationGoes(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        $this->signIn('admin');
        $this->enableCsrfToken();
        $this->door('admin');
        $this->get('/admin/settings');
        $this->assertResponseContains('name="notify[review][]" value="telegram"');
        $this->assertResponseContains('aria-label="A changeset is ready for review: Telegram" checked');
        $this->assertResponseContains('aria-label="A changeset is ready for review: email">', 'email not chosen by default');

        $this->enableCsrfToken();
        $this->door('admin');
        $this->post('/admin/settings', ['site_name' => 'Site', 'notify' => [
            'review' => ['email', 'telegram'], 'message' => ['email'], 'payment' => ['bogus'],
        ]]);
        $this->assertRedirect('/admin/settings');
        $settings = new SettingsService();
        $this->assertSame('email,telegram', $settings->get('notify_review'));
        $this->assertSame('', $settings->get('notify_published'), 'nothing ticked: off');
        $this->assertSame('email', $settings->get('notify_message'));
        $this->assertSame('', $settings->get('notify_payment'));

        // A channel that isn't configured shows disabled and keeps what was chosen.
        Configure::write('Imprimatur.telegram', ['token' => '', 'chatId' => '']);
        $this->enableCsrfToken();
        $this->door('admin');
        $this->get('/admin/settings');
        $this->assertResponseContains('aria-label="A changeset is ready for review: Telegram" checked disabled');
        $this->enableCsrfToken();
        $this->door('admin');
        $this->post('/admin/settings', ['site_name' => 'Site', 'notify' => ['review' => ['email']]]);
        $this->assertSame('email,telegram', (new SettingsService())->get('notify_review'));
    }
}
