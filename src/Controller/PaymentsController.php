<?php
declare(strict_types=1);

namespace App\Controller;

use App\Network\ClientIp;
use App\Payment\CheckoutService;
use App\Payment\PaymentException;
use App\Payment\PaymentRecorder;
use App\Payment\Prices;
use App\Payment\StripeSignature;
use App\Service\SettingsService;
use App\Site\SiteLocale;
use App\Site\SiteNode;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Throwable;

/**
 * Payments (donations, tips…), the public door's only other writes besides the contact form
 * (both doors):
 *
 *   POST /_pay                     page, price (a key): 303 to Stripe's payment page
 *   GET  /_pay/thanks/{id}/{key}   page {id} with that button's "thank you"
 *   POST /_stripe/webhook             Stripe's events, signature checked
 *
 * Nothing here can change content: the button names a page and a key from the allowlist, and
 * the webhook only adds to the payments ledger. Page slugs can't contain "_", so no page can take
 * these paths.
 */
class PaymentsController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function pay(): Response
    {
        $this->request->allowMethod('post');
        $state = (new SiteStateFactory())->live();
        $key = (string)$this->request->getData('price');
        $node = CheckoutService::buttonPage($state, $this->request->getData('page'), $key);
        if ($node === null) {
            return $this->notFound($state);
        }

        return SiteLocale::in($state->language($node), fn(): Response => $this->checkout($state, $node, $key));
    }

    /**
     * Runs in the page's language, which the messages shown on it are in.
     */
    private function checkout(SiteState $state, SiteNode $node, string $key): Response
    {
        if (!$this->sameOrigin()) {
            return $this->page(
                $state,
                $node,
                403,
                $key,
                __('The payment didn\'t start: the button must be used from this site\'s own page.'),
            );
        }
        if (!Prices::enabledInSettings()) {
            // Turned off since the page was loaded: the page comes back without the button.
            return $this->page($state, $node, 503, $key, __('Payments aren\'t available right now.'));
        }
        /** @var list<string> $proxies */
        $proxies = (array)Configure::read('Imprimatur.trustedProxies', []);
        $service = new CheckoutService();
        if (!$service->allow(ClientIp::of($this->request, $proxies))) {
            return $this->page(
                $state,
                $node,
                429,
                $key,
                __('Too many tries from your connection. Please try again in a few minutes.'),
            );
        }

        $path = (string)$state->path($node->id);
        try {
            $url = $service->checkout(
                $key,
                $node,
                $this->absolute($path),
                $this->absolute('/_pay/thanks/' . $node->id . '/' . $key),
            );
        } catch (PaymentException $e) {
            Log::warning('Payment not started: ' . $e->getMessage());

            return $this->page($state, $node, 503, $key, __('The payment couldn\'t start right now. Please try again later.'));
        }

        return $this->private($this->response->withStatus(303)->withLocation($url));
    }

    public function thanks(string $id, string $key): Response
    {
        $state = (new SiteStateFactory())->live();
        $node = CheckoutService::buttonPage($state, $id, $key);
        if ($node === null) {
            return $this->notFound($state);
        }

        return $this->page($state, $node, 200, $key, null);
    }

    /**
     * Stripe's events. 400 for anything not signed with the endpoint's secret; 500 when an event
     * couldn't be recorded, so Stripe sends it again; 200 for everything else, including events
     * about other things on the account.
     */
    public function webhook(): Response
    {
        $this->request->allowMethod('post');
        $payload = (string)$this->request->getBody();
        $problem = StripeSignature::problem(
            $payload,
            $this->request->getHeaderLine('Stripe-Signature'),
            (string)Configure::read('Imprimatur.stripe.webhookSecret', ''),
        );
        $settings = new SettingsService();
        if ($problem !== null) {
            // Only worth remembering when it came with a Stripe header at all: a stranger
            // posting at the address is noise.
            if ($this->request->getHeaderLine('Stripe-Signature') !== '') {
                Log::warning('Stripe webhook refused: ' . $problem);
                $settings->set('stripe_webhook_refused', DateTime::now()->toIso8601String() . ' ' . $problem);
            }

            return $this->json(400, ['error' => 'invalid signature']);
        }
        $event = json_decode($payload, true);
        if (!is_array($event)) {
            return $this->json(400, ['error' => 'invalid payload']);
        }
        try {
            $outcome = (new PaymentRecorder())->handle($event);
        } catch (Throwable $e) {
            Log::error(sprintf('Stripe webhook %s failed: %s', $event['type'] ?? '?', $e->getMessage()));

            return $this->json(500, ['error' => 'not recorded']);
        }
        $settings->set('stripe_webhook_ok', DateTime::now()->toIso8601String());

        return $this->json(200, ['received' => true, 'outcome' => $outcome]);
    }

    private function page(SiteState $state, SiteNode $node, int $status, string $key, ?string $notice): Response
    {
        $button = ['key' => $key, 'status' => $notice === null ? 'thanks' : 'failed', 'notice' => $notice];
        $html = (new SiteRenderer())->page($state, $node, '', null, null, $button)->html;

        return $this->private($this->response->withStatus($status)->withType('html'))
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withStringBody($html);
    }

    private function notFound(SiteState $state): Response
    {
        return $this->private($this->response->withStatus(404)->withType('html'))
            ->withStringBody((new SiteRenderer())->notFound($state));
    }

    /**
     * @param array<string, mixed> $body
     */
    private function json(int $status, array $body): Response
    {
        return $this->private($this->response->withStatus($status)->withType('json'))
            ->withStringBody((string)json_encode($body));
    }

    /**
     * Where Stripe sends people back: on this site, from SITE_URL (or the request's own host
     * in development).
     */
    private function absolute(string $path): string
    {
        $base = rtrim((string)Configure::read('Imprimatur.siteUrl'), '/');
        if ($base === '') {
            $uri = $this->request->getUri();
            $base = $uri->getScheme() . '://' . $uri->getAuthority();
        }

        return $base . $path;
    }

    /**
     * Same rule as the contact form: when the browser says where the post came from, it must be
     * this host.
     */
    private function sameOrigin(): bool
    {
        $host = strtolower($this->request->getUri()->getHost());
        $origin = $this->request->getHeaderLine('Origin') ?: $this->request->getHeaderLine('Referer');
        if ($origin === '') {
            return true;
        }
        $from = parse_url($origin, PHP_URL_HOST);

        return is_string($from) && strtolower($from) === $host;
    }

    private function private(Response $response): Response
    {
        return $response->withHeader('Cache-Control', 'no-store');
    }
}
