<?php
declare(strict_types=1);

use Migrations\BaseMigration;

/**
 * Payments through Stripe Checkout (donations, tips…).
 *
 * `payment_prices` is the allowlist: the Stripe prices the site may charge, each under a short
 * key that content uses (`::payment{price="tip"}`). Only an Admin adds or removes one, and its
 * amount is read from Stripe, never typed in, so neither an agent nor a page can change what
 * people pay or where the money goes.
 *
 * `payments` records what Stripe reports through the webhook: amounts and Stripe's ids, nothing
 * about the person (their name and address stay in Stripe, a link away).
 */
class CreatePayments extends BaseMigration
{
    public function change(): void
    {
        $this->table('payment_prices')
            ->addColumn('price_key', 'string', ['limit' => 60])
            ->addColumn('stripe_price_id', 'string', ['limit' => 255])
            ->addColumn('product_name', 'string', ['limit' => 255])
            ->addColumn('currency', 'string', ['limit' => 3])
            // Null when the customer chooses the amount (a "pay what you want" price).
            ->addColumn('unit_amount', 'integer', ['null' => true])
            ->addColumn('custom_minimum', 'integer', ['null' => true])
            ->addColumn('custom_preset', 'integer', ['null' => true])
            // month or year for a recurring price, null for a one-time one.
            ->addColumn('recurring_interval', 'string', ['limit' => 10, 'null' => true])
            ->addColumn('recurring_count', 'integer', ['null' => true])
            ->addColumn('active', 'boolean', ['default' => true])
            ->addColumn('livemode', 'boolean', ['default' => false])
            ->addColumn('checked', 'datetime')
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['price_key'], ['unique' => true])
            ->create();

        $this->table('payments')
            // The Checkout Session (cs_…) for a first payment, the invoice (in_…) for a renewal.
            ->addColumn('stripe_id', 'string', ['limit' => 255])
            ->addColumn('kind', 'string', ['limit' => 10])
            ->addColumn('payment_intent_id', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('subscription_id', 'string', ['limit' => 255, 'null' => true])
            ->addColumn('price_key', 'string', ['limit' => 60, 'null' => true])
            // What the button said the payment is for (its `for`): donation, tip…
            ->addColumn('purpose', 'string', ['limit' => 40, 'default' => 'payment'])
            ->addColumn('page_id', 'integer', ['null' => true])
            ->addColumn('amount', 'integer')
            ->addColumn('currency', 'string', ['limit' => 3])
            // pending (bank payments still clearing), paid, failed, refunded, partly_refunded
            ->addColumn('status', 'string', ['limit' => 20])
            ->addColumn('amount_refunded', 'integer', ['default' => 0])
            ->addColumn('livemode', 'boolean', ['default' => false])
            ->addColumn('created', 'datetime')
            ->addColumn('modified', 'datetime')
            ->addIndex(['stripe_id'], ['unique' => true])
            ->addIndex(['payment_intent_id'])
            ->addIndex(['created'])
            ->create();
    }
}
