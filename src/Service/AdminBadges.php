<?php
declare(strict_types=1);

namespace App\Service;

use Cake\I18n\DateTime;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * The counts the admin's menu flags with badges: changesets waiting for review, pages changed in
 * the changeset one works in, contact messages to handle and recent payments. A few COUNT
 * queries per admin page; what a role can't open isn't counted.
 */
class AdminBadges
{
    use LocatorAwareTrait;

    /**
     * How far back a payment counts as new, by the `payments_new_period` setting.
     */
    public const PAYMENT_PERIODS = [
        'week' => ['label' => 'the last 7 days', 'modify' => '-7 days'],
        'month' => ['label' => 'the last 30 days', 'modify' => '-30 days'],
        'year' => ['label' => 'the last 12 months', 'modify' => '-1 year'],
    ];

    /**
     * Payment statuses that mean money was received (even if some went back since).
     */
    public const RECEIVED = ['paid', 'partly_refunded', 'refunded'];

    public function __construct(private readonly SettingsService $settings = new SettingsService())
    {
    }

    /**
     * @param string|null $role The signed-in person's role.
     * @param int|null $changesetId The changeset they work in.
     * @param bool $paymentsEnabled Payments are on in Settings.
     * @return array{review: int, pages: int, messages: int, payments: int}
     */
    public function counts(?string $role, ?int $changesetId, bool $paymentsEnabled): array
    {
        $admin = $role === 'admin';

        return [
            'review' => $this->count('Changesets', ['state' => 'in_review']),
            'pages' => $changesetId === null ? 0 : $this->pagesChanged($changesetId),
            'messages' => $admin ? $this->count('ContactMessages', ['handled IS' => null]) : 0,
            'payments' => $admin && $paymentsEnabled ? $this->newPayments() : 0,
        ];
    }

    /**
     * Payments received since the start of the period chosen in Settings.
     */
    public function newPayments(): int
    {
        return $this->count('Payments', ['status IN' => self::RECEIVED, 'created >=' => $this->paymentsSince()]);
    }

    /**
     * When a payment stops counting as new.
     */
    public function paymentsSince(): DateTime
    {
        return DateTime::now()->modify(self::PAYMENT_PERIODS[$this->paymentPeriod()]['modify']);
    }

    /**
     * The chosen period's key (week, month or year); week when the setting holds anything else.
     */
    public function paymentPeriod(): string
    {
        $period = (string)$this->settings->get('payments_new_period');

        return isset(self::PAYMENT_PERIODS[$period]) ? $period : 'week';
    }

    /**
     * Pages edited, moved or removed in a changeset.
     */
    private function pagesChanged(int $changesetId): int
    {
        return $this->fetchTable('ChangesetItems')->find()
            ->select(['target_id'])
            ->distinct(['target_id'])
            ->where([
                'changeset_id' => $changesetId,
                'kind IN' => ['revision', 'move', 'delete'],
                'target_id IS NOT' => null,
            ])
            ->count();
    }

    /**
     * @param array<string, mixed> $conditions
     */
    private function count(string $table, array $conditions): int
    {
        return $this->fetchTable($table)->find()->where($conditions)->count();
    }
}
