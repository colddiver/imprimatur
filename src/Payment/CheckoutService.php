<?php
declare(strict_types=1);

namespace App\Payment;

use App\Site\SiteNode;
use App\Site\SiteState;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Utility\Security;

/**
 * Turns a click on a payment button into a Stripe Checkout Session. Only for a live page whose
 * Markdown has a payment button with that price key, and a price on the allowlist that is still
 * active: the button sends a key and a page, never an amount, a Stripe ID or what it is for
 * (that is read from the page).
 */
class CheckoutService
{
    public const RATE_CACHE = '_imprimatur_rate_';

    public function __construct(
        private readonly ?StripeClient $stripe = null,
        private readonly PriceCatalog $prices = new PriceCatalog(),
    ) {
    }

    /**
     * A live page with a payment button for this key.
     */
    public static function buttonPage(SiteState $state, mixed $pageId, string $key): ?SiteNode
    {
        if (!is_scalar($pageId) || !preg_match('/^\d{1,10}$/', (string)$pageId)) {
            return null;
        }
        $node = $state->node((int)$pageId);
        if ($node === null || !$node->hasContent() || !in_array($key, PriceCatalog::keysIn($node->body), true)) {
            return null;
        }

        return $node;
    }

    /**
     * Counts a checkout from this address; false when it is over the limit.
     */
    public function allow(string $ip, ?int $limit = null): bool
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP) === false ? false : inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16) {
            $packed = substr($packed, 0, 8);
        }
        $key = 'checkout_' . hash_hmac('sha256', $packed === false ? $ip : $packed, Security::getSalt());
        $count = (int)Cache::read($key, self::RATE_CACHE) + 1;
        Cache::write($key, $count, self::RATE_CACHE);

        return $count <= ($limit ?? (int)Configure::read('Imprimatur.stripe.checkoutLimit', 10));
    }

    /**
     * Creates the Checkout Session and returns the address of Stripe's payment page.
     *
     * @param string $pageUrl The page's absolute address (where "back" leads).
     * @param string $thanksUrl Where Stripe sends people after paying.
     * @throws \App\Payment\PaymentException
     */
    public function checkout(string $key, SiteNode $page, string $pageUrl, string $thanksUrl): string
    {
        $stripe = $this->stripe ?? StripeClient::fromConfig()
            ?? throw new PaymentException('Payments aren\'t set up on this site yet.');
        $price = $this->prices->get($key);
        $priceId = $this->prices->stripePriceId($key);
        if ($price === null || $priceId === null || !$price->active) {
            throw new PaymentException('This payment option isn\'t available any more.');
        }

        $purpose = self::purposeOn($page, $key);
        $metadata = self::metadata($key, $page->id, $purpose);
        $params = [
            'mode' => $price->recurring() ? 'subscription' : 'payment',
            'line_items' => [['price' => $priceId, 'quantity' => 1]],
            'success_url' => $thanksUrl,
            'cancel_url' => $pageUrl,
            'metadata' => $metadata,
        ];
        if ($price->recurring()) {
            $params['subscription_data'] = ['metadata' => $metadata];
        } else {
            // Stripe's button says "Donate" for a donation (in French, "un don"), "Pay" otherwise.
            $params['submit_type'] = preg_match('/^(donat|don\b)/i', $purpose) ? 'donate' : 'pay';
            $params['payment_intent_data'] = ['metadata' => $metadata];
        }
        $session = $stripe->createCheckoutSession($params);
        $url = $session['url'] ?? null;
        if (!is_string($url) || !str_starts_with($url, 'https://')) {
            throw new PaymentException('Stripe didn\'t return a payment page.');
        }

        return $url;
    }

    /**
     * What Imprimatur writes on the sessions and subscriptions it creates, so the webhook knows
     * its own among everything else on the Stripe account (another app, another site).
     *
     * @return array<string, string>
     */
    public static function metadata(string $key, int $pageId, string $purpose = 'payment'): array
    {
        return ['imprimatur_site' => self::siteId(), 'price_key' => $key, 'page_id' => (string)$pageId, 'for' => $purpose];
    }

    /**
     * What the page's first button for this key says the payment is for.
     */
    public static function purposeOn(SiteNode $page, string $key): string
    {
        foreach (PriceCatalog::buttonsIn($page->body) as $button) {
            if ($button['price'] === $key) {
                return $button['for'];
            }
        }

        return 'payment';
    }

    /**
     * This site's name in Stripe metadata: its host name.
     */
    public static function siteId(): string
    {
        $host = parse_url((string)Configure::read('Imprimatur.siteUrl'), PHP_URL_HOST);

        return is_string($host) && $host !== '' ? strtolower($host) : 'imprimatur';
    }
}
