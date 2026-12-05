<?php
declare(strict_types=1);

namespace App\Payment;

use App\Markdown\DirectiveSyntax;
use App\Site\SiteStateFactory;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * The allowlist of Stripe prices the site may charge, each under a short key that content uses:
 * `::payment[Support us]{price="tip"}`. An Admin adds a price by its Stripe ID; what it costs,
 * in which currency and how often is read from Stripe and refreshed from there, never typed in.
 * Agents read the list (GET /api/site) and can't change it.
 */
class PriceCatalog
{
    private const KEY = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /**
     * Every allowed price, by key.
     *
     * @return array<string, \App\Payment\PriceView>
     */
    public function all(): array
    {
        $out = [];
        foreach ($this->table()->find()->orderBy(['price_key' => 'ASC'])->all() as $row) {
            $view = PriceView::fromEntity($row);
            $out[$view->key] = $view;
        }

        return $out;
    }

    public function get(string $key): ?PriceView
    {
        $row = $this->table()->find()->where(['price_key' => $key])->first();

        return $row === null ? null : PriceView::fromEntity($row);
    }

    public function stripePriceId(string $key): ?string
    {
        $row = $this->table()->find()->where(['price_key' => $key])->first();

        return $row === null ? null : (string)$row->get('stripe_price_id');
    }

    /**
     * Allows a Stripe price under a key.
     *
     * @throws \App\Payment\PaymentException
     */
    public function add(string $key, string $priceId, StripeClient $stripe): PriceView
    {
        $key = strtolower(trim($key));
        if (!preg_match(self::KEY, $key) || strlen($key) > 60) {
            throw new PaymentException('A key is lower-case letters, digits and single dashes, like "bikemeter-tip".');
        }
        if ($this->table()->exists(['price_key' => $key])) {
            throw new PaymentException(sprintf('The key "%s" is already used.', $key));
        }
        $row = $this->table()->newEmptyEntity();
        $row->set('price_key', $key);
        $this->fill($row, $stripe->price(trim($priceId)), $stripe);
        $this->table()->saveOrFail($row);

        return PriceView::fromEntity($row);
    }

    /**
     * Points a key at another Stripe price: pages using the key charge the new one from then on.
     * Stripe prices can't change their amount, and test prices don't exist with a live key, so
     * this is how a payment's amount changes, and how a site goes from test to live.
     *
     * @throws \App\Payment\PaymentException
     */
    public function replace(string $key, string $priceId, StripeClient $stripe): PriceView
    {
        $row = $this->table()->find()->where(['price_key' => $key])->first()
            ?? throw new PaymentException(sprintf('No price "%s".', $key));
        $this->fill($row, $stripe->price(trim($priceId)), $stripe);
        $this->table()->saveOrFail($row);

        return PriceView::fromEntity($row);
    }

    /**
     * Reads every allowed price from Stripe again (amount, product name, still active).
     *
     * @return list<string> Problems, one per price that couldn't be refreshed.
     */
    public function refresh(StripeClient $stripe): array
    {
        $problems = [];
        foreach ($this->table()->find()->all() as $row) {
            try {
                $this->fill($row, $stripe->price((string)$row->get('stripe_price_id')), $stripe);
                $this->table()->saveOrFail($row);
            } catch (PaymentException $e) {
                $problems[] = sprintf('%s: %s', $row->get('price_key'), $e->getMessage());
            }
        }

        return $problems;
    }

    /**
     * Removes a price from the allowlist. Refused while a live page uses it; a changeset that
     * still uses it fails its checks until the button goes.
     *
     * @throws \App\Payment\PaymentException
     */
    public function remove(string $key): void
    {
        $row = $this->table()->find()->where(['price_key' => $key])->first()
            ?? throw new PaymentException(sprintf('No price "%s".', $key));
        $pages = $this->livePagesUsing($key);
        if ($pages !== []) {
            throw new PaymentException(sprintf(
                '"%s" is on %s. Take the payment button off first.',
                $key,
                implode(', ', $pages),
            ));
        }
        $this->table()->deleteOrFail($row);
    }

    /**
     * Paths of the live pages with a payment button for this key.
     *
     * @return list<string>
     */
    public function livePagesUsing(string $key): array
    {
        $state = (new SiteStateFactory())->published();
        $paths = [];
        foreach ($state->visibleNodes() as $node) {
            if (in_array($key, self::keysIn($node->body), true)) {
                $paths[] = (string)$state->path($node->id);
            }
        }

        return $paths;
    }

    /**
     * The price keys of the payment buttons in a page's Markdown.
     *
     * @return list<string>
     */
    public static function keysIn(string $markdown): array
    {
        return array_values(array_unique(array_column(self::buttonsIn($markdown), 'price')));
    }

    /**
     * The payment buttons in a page's Markdown, in order: their price key and what they are for.
     *
     * @return list<array{price: string, for: string}>
     */
    public static function buttonsIn(string $markdown): array
    {
        $buttons = [];
        foreach (preg_split('/\R/', $markdown) ?: [] as $line) {
            $directive = DirectiveSyntax::parseOpening($line);
            if ($directive === null || $directive['name'] !== 'payment' || $directive['fence'] !== 2) {
                continue;
            }
            $price = $directive['attributes']['price'] ?? '';
            if ($price !== '') {
                $buttons[] = ['price' => $price, 'for' => self::purpose($directive['attributes']['for'] ?? null)];
            }
        }

        return $buttons;
    }

    /**
     * What a payment is for, as stored and shown: the button's `for`, tidied, or "payment".
     */
    public static function purpose(?string $for): string
    {
        $for = trim((string)preg_replace('/\s+/', ' ', (string)$for));

        return $for === '' ? 'payment' : mb_substr($for, 0, 40);
    }

    /**
     * @param array<string, mixed> $price Stripe's price, with its product expanded.
     */
    private function fill(EntityInterface $row, array $price, StripeClient $stripe): void
    {
        $product = $price['product'] ?? null;
        if (!is_array($product)) {
            throw new PaymentException('Stripe didn\'t return the price\'s product.');
        }
        if (($price['livemode'] ?? null) !== $stripe->livemode()) {
            // Can't happen with one key; said plainly in case the key changes.
            throw new PaymentException('This price belongs to the other mode (test or live) than STRIPE_SECRET_KEY.');
        }
        if (($price['billing_scheme'] ?? 'per_unit') !== 'per_unit' || ($price['recurring']['usage_type'] ?? 'licensed') !== 'licensed') {
            throw new PaymentException('Tiered and metered prices can\'t be used here. Use a fixed or "customer chooses" price.');
        }
        $custom = $price['custom_unit_amount'] ?? null;
        $recurring = $price['recurring'] ?? null;
        if ($custom !== null && $recurring !== null) {
            throw new PaymentException('Stripe doesn\'t allow "customer chooses" amounts on recurring prices.');
        }
        if ($custom === null && !is_int($price['unit_amount'] ?? null)) {
            throw new PaymentException('This price has no amount.');
        }

        $row->set('stripe_price_id', (string)$price['id']);
        $row->set('product_name', mb_substr((string)($product['name'] ?? ''), 0, 255));
        $row->set('currency', strtolower((string)$price['currency']));
        $row->set('unit_amount', $custom === null ? (int)$price['unit_amount'] : null);
        $row->set('custom_minimum', is_array($custom) && isset($custom['minimum']) ? (int)$custom['minimum'] : null);
        $row->set('custom_preset', is_array($custom) && isset($custom['preset']) ? (int)$custom['preset'] : null);
        $row->set('recurring_interval', is_array($recurring) ? (string)$recurring['interval'] : null);
        $row->set('recurring_count', is_array($recurring) ? (int)($recurring['interval_count'] ?? 1) : null);
        $row->set('active', (bool)($price['active'] ?? false) && (bool)($product['active'] ?? false));
        $row->set('livemode', (bool)$price['livemode']);
        $row->set('checked', DateTime::now());
    }

    private function table(): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get('PaymentPrices');
    }
}
