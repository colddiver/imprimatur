<?php
declare(strict_types=1);

namespace App\Payment;

use App\Notification\NotificationService;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;

/**
 * Records what Stripe's webhook reports about Imprimatur's own Checkout Sessions: a payment
 * (donation, tip…) paid (or, for bank payments, pending then paid or failed), a recurring one
 * renewed, a refund. Events about anything else on the Stripe account are acknowledged and left alone.
 * Every handler can run twice for the same event (Stripe retries): the second time changes
 * nothing and notifies nobody.
 *
 * Only amounts and Stripe's ids are kept. Who paid stays in Stripe.
 */
class PaymentRecorder
{
    public function __construct(private readonly NotificationService $notifications = new NotificationService())
    {
    }

    /**
     * @param array<string, mixed> $event A Stripe event, decoded.
     * @return string What was done, for the log and the response.
     */
    public function handle(array $event): string
    {
        $object = $event['data']['object'] ?? null;
        if (!is_array($object)) {
            return 'ignored: no object';
        }

        return match ((string)($event['type'] ?? '')) {
            'checkout.session.completed' => $this->sessionCompleted($object),
            'checkout.session.async_payment_succeeded' => $this->sessionSettled($object, 'paid'),
            'checkout.session.async_payment_failed' => $this->sessionSettled($object, 'failed'),
            'invoice.paid' => $this->invoicePaid($object),
            'charge.refunded' => $this->chargeRefunded($object),
            default => 'ignored: ' . ($event['type'] ?? 'no type'),
        };
    }

    /**
     * @param array<string, mixed> $session
     */
    private function sessionCompleted(array $session): string
    {
        $metadata = $this->ours($session['metadata'] ?? null);
        if ($metadata === null) {
            return 'ignored: not this site\'s';
        }
        if ($this->table()->exists(['stripe_id' => (string)$session['id']])) {
            return 'already recorded';
        }
        $paid = in_array($session['payment_status'] ?? '', ['paid', 'no_payment_required'], true);
        $row = $this->table()->newEntity([
            'stripe_id' => (string)$session['id'],
            'kind' => 'checkout',
            'payment_intent_id' => is_string($session['payment_intent'] ?? null) ? $session['payment_intent'] : null,
            'subscription_id' => is_string($session['subscription'] ?? null) ? $session['subscription'] : null,
            'price_key' => $metadata['price_key'] ?? null,
            'purpose' => PriceCatalog::purpose(is_string($metadata['for'] ?? null) ? $metadata['for'] : null),
            'page_id' => isset($metadata['page_id']) && ctype_digit((string)$metadata['page_id']) ? (int)$metadata['page_id'] : null,
            'amount' => (int)($session['amount_total'] ?? 0),
            'currency' => strtolower((string)($session['currency'] ?? '')),
            'status' => $paid ? 'paid' : 'pending',
            'livemode' => (bool)($session['livemode'] ?? false),
        ], ['accessibleFields' => ['*' => true]]);
        $this->table()->saveOrFail($row);
        if ($paid) {
            $this->announce($row, ($session['mode'] ?? '') === 'subscription' ? 'New recurring %s' : 'New %s');
        }

        return $paid ? 'recorded: paid' : 'recorded: pending';
    }

    /**
     * A bank payment cleared or failed, days after the session completed.
     *
     * @param array<string, mixed> $session
     */
    private function sessionSettled(array $session, string $status): string
    {
        if ($this->ours($session['metadata'] ?? null) === null) {
            return 'ignored: not this site\'s';
        }
        $row = $this->table()->find()->where(['stripe_id' => (string)$session['id']])->first();
        if ($row === null) {
            // The "completed" event hasn't arrived (or failed): record it now.
            $this->sessionCompleted(['payment_status' => $status === 'paid' ? 'paid' : 'unpaid'] + $session);
            $row = $this->table()->find()->where(['stripe_id' => (string)$session['id']])->firstOrFail();
            if ($status === 'paid') {
                return 'recorded: paid';
            }
        }
        if ($row->get('status') === $status) {
            return 'already ' . $status;
        }
        $row->set('status', $status);
        $this->table()->saveOrFail($row);
        if ($status === 'paid') {
            $this->announce($row, '%s cleared');
        }

        return 'updated: ' . $status;
    }

    /**
     * A recurring payment charged again. The first invoice is the Checkout Session's own and is
     * recorded through it.
     *
     * @param array<string, mixed> $invoice
     */
    private function invoicePaid(array $invoice): string
    {
        if (($invoice['billing_reason'] ?? '') !== 'subscription_cycle') {
            return 'ignored: not a renewal';
        }
        // Where the subscription's metadata sits depends on the API version of the endpoint.
        $metadata = $this->ours(
            $invoice['parent']['subscription_details']['metadata']
            ?? $invoice['subscription_details']['metadata']
            ?? null,
        );
        if ($metadata === null) {
            return 'ignored: not this site\'s';
        }
        if ($this->table()->exists(['stripe_id' => (string)$invoice['id']])) {
            return 'already recorded';
        }
        $subscription = $invoice['parent']['subscription_details']['subscription'] ?? $invoice['subscription'] ?? null;
        $row = $this->table()->newEntity([
            'stripe_id' => (string)$invoice['id'],
            'kind' => 'renewal',
            'payment_intent_id' => is_string($invoice['payment_intent'] ?? null) ? $invoice['payment_intent'] : null,
            'subscription_id' => is_string($subscription) ? $subscription : null,
            'price_key' => $metadata['price_key'] ?? null,
            'purpose' => PriceCatalog::purpose(is_string($metadata['for'] ?? null) ? $metadata['for'] : null),
            'page_id' => isset($metadata['page_id']) && ctype_digit((string)$metadata['page_id']) ? (int)$metadata['page_id'] : null,
            'amount' => (int)($invoice['amount_paid'] ?? 0),
            'currency' => strtolower((string)($invoice['currency'] ?? '')),
            'status' => 'paid',
            'livemode' => (bool)($invoice['livemode'] ?? false),
        ], ['accessibleFields' => ['*' => true]]);
        $this->table()->saveOrFail($row);
        $this->announce($row, '%s renewed');

        return 'recorded: renewal';
    }

    /**
     * @param array<string, mixed> $charge
     */
    private function chargeRefunded(array $charge): string
    {
        $intent = $charge['payment_intent'] ?? null;
        $row = is_string($intent) ? $this->table()->find()->where(['payment_intent_id' => $intent])->first() : null;
        if ($row === null) {
            return 'ignored: no payment of this site\'s';
        }
        $refunded = (int)($charge['amount_refunded'] ?? 0);
        $status = $refunded >= (int)($charge['amount'] ?? 0) ? 'refunded' : 'partly_refunded';
        if ($row->get('status') === $status && (int)$row->get('amount_refunded') === $refunded) {
            return 'already ' . $status;
        }
        $row->set('status', $status);
        $row->set('amount_refunded', $refunded);
        $this->table()->saveOrFail($row);

        return 'updated: ' . $status;
    }

    /**
     * The metadata, when it marks one of this site's sessions.
     *
     * @return array<string, mixed>|null
     */
    private function ours(mixed $metadata): ?array
    {
        return is_array($metadata) && ($metadata['imprimatur_site'] ?? null) === CheckoutService::siteId() ? $metadata : null;
    }

    /**
     * @param string $what A sentence start with %s for what the payment is for ("New %s").
     */
    private function announce(EntityInterface $row, string $what): void
    {
        $purpose = (string)$row->get('purpose');
        $text = sprintf($what, $purpose);
        $this->notifications->payment(
            str_starts_with($what, '%s') ? mb_strtoupper(mb_substr($text, 0, 1)) . mb_substr($text, 1) : $text,
            Money::format((int)$row->get('amount'), (string)$row->get('currency')),
            $row->get('price_key') === null ? null : (string)$row->get('price_key'),
            (bool)$row->get('livemode'),
        );
    }

    private function table(): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get('Payments');
    }
}
