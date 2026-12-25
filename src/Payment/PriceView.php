<?php
declare(strict_types=1);

namespace App\Payment;

use Cake\Datasource\EntityInterface;

/**
 * An allowed price as content and themes see it.
 */
final class PriceView
{
    public function __construct(
        public readonly string $key,
        public readonly string $productName,
        public readonly string $currency,
        public readonly ?int $unitAmount,
        public readonly ?string $interval,
        public readonly int $intervalCount,
        public readonly bool $active,
        public readonly bool $livemode,
    ) {
    }

    public static function fromEntity(EntityInterface $row): self
    {
        return new self(
            (string)$row->get('price_key'),
            (string)$row->get('product_name'),
            (string)$row->get('currency'),
            $row->get('unit_amount') === null ? null : (int)$row->get('unit_amount'),
            $row->get('recurring_interval') === null ? null : (string)$row->get('recurring_interval'),
            (int)($row->get('recurring_count') ?? 1),
            (bool)$row->get('active'),
            (bool)$row->get('livemode'),
        );
    }

    /**
     * True when the person paying chooses the amount.
     */
    public function customAmount(): bool
    {
        return $this->unitAmount === null;
    }

    public function recurring(): bool
    {
        return $this->interval !== null;
    }

    /**
     * "CA$5", "CA$5 a month", "CA$20 every 3 months", "any amount (CAD)".
     */
    public function amountText(): string
    {
        if ($this->unitAmount === null) {
            return __('any amount ({0})', strtoupper($this->currency));
        }
        $amount = Money::format($this->unitAmount, $this->currency);
        if ($this->interval === null) {
            return $amount;
        }

        $several = $this->intervalCount > 1;

        // Stripe's intervals. Whole sentences: other languages don't build them the same way.
        return match ($this->interval) {
            'day' => $several ? __('{0} every {1} days', $amount, $this->intervalCount) : __('{0} a day', $amount),
            'week' => $several ? __('{0} every {1} weeks', $amount, $this->intervalCount) : __('{0} a week', $amount),
            'year' => $several ? __('{0} every {1} years', $amount, $this->intervalCount) : __('{0} a year', $amount),
            default => $several ? __('{0} every {1} months', $amount, $this->intervalCount) : __('{0} a month', $amount),
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key,
            'available' => true,
            'product' => $this->productName,
            'amount' => $this->amountText(),
            'currency' => strtoupper($this->currency),
            'unit_amount' => $this->unitAmount,
            'custom_amount' => $this->customAmount(),
            'interval' => $this->interval,
            'interval_count' => $this->interval === null ? null : $this->intervalCount,
            'active' => $this->active,
        ];
    }
}
