<?php
declare(strict_types=1);

namespace App\Payment;

/**
 * What a theme's payment template gets (as $paymentForm), besides the button's price
 * ($attributes['price']: key, product, amount, currency, interval…): where the form posts and
 * the state after a payment. The form posts `page` and `price` (the key) and nothing else.
 */
final class PaymentButtonView
{
    public const ACTION = '/_pay';

    /**
     * @param int $pageId The page the button is on.
     * @param bool $disabled In a preview: shown, but it doesn't charge anyone.
     * @param array<string, mixed>|null $state key, status (thanks, failed), notice.
     * @return array<string, mixed>
     */
    public static function data(int $pageId, bool $disabled, ?array $state = null): array
    {
        return [
            'pageId' => $pageId,
            'action' => self::ACTION,
            'disabled' => $disabled,
            'key' => isset($state['key']) ? (string)$state['key'] : null,
            'status' => (string)($state['status'] ?? ''),
            'notice' => isset($state['notice']) ? (string)$state['notice'] : null,
        ];
    }
}
