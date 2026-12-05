<?php
declare(strict_types=1);

namespace App\Payment;

use App\Service\SettingsService;

/**
 * What rendering needs to know about payments: whether they are turned on in Settings, the
 * allowed prices, whether Stripe is set up, and in which mode (a test price can't be charged
 * with a live key).
 */
final class Prices
{
    /**
     * @param array<string, \App\Payment\PriceView> $byKey
     */
    public function __construct(
        public readonly array $byKey,
        public readonly bool $ready,
        public readonly bool $livemode,
        public readonly bool $enabled = true,
    ) {
    }

    /**
     * The allowlist from the database and the Stripe key from the configuration.
     */
    public static function current(): self
    {
        $stripe = StripeClient::fromConfig();

        return new self(
            (new PriceCatalog())->all(),
            $stripe !== null,
            $stripe?->livemode() ?? false,
            self::enabledInSettings(),
        );
    }

    /**
     * Whether payments are turned on in Settings.
     */
    public static function enabledInSettings(): bool
    {
        return (string)(new SettingsService())->get('payments_enabled') === '1';
    }

    /**
     * Null when the key can be charged, else why not.
     */
    public function problem(string $key): ?string
    {
        $price = $this->byKey[$key] ?? null;

        return match (true) {
            !$this->ready => 'payments aren\'t set up on this site (STRIPE_SECRET_KEY)',
            $price === null => sprintf('there is no price "%s" in Admin → Payments', $key),
            !$price->active => sprintf('the price "%s" is no longer active in Stripe', $key),
            $price->livemode !== $this->livemode => sprintf(
                'the price "%s" is a %s price, and the site uses a %s key',
                $key,
                $price->livemode ? 'live' : 'test',
                $this->livemode ? 'live' : 'test',
            ),
            default => null,
        };
    }
}
