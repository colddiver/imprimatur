<?php
declare(strict_types=1);

namespace App\Notification;

use App\Service\AuthorNames;
use App\Service\CheckRunner;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Log\Log;
use RuntimeException;
use Throwable;

/**
 * Tells people what needs them: a changeset is ready for review, a changeset was published, a
 * message came through the contact form, a payment came in.
 * Sent to Telegram when it's configured. A notification that fails is logged and never stops
 * the action that caused it.
 */
class NotificationService
{
    private ?TelegramChannel $telegram;

    /**
     * @param \App\Notification\TelegramChannel|false|null $telegram null: from the configuration;
     *   false: none.
     */
    public function __construct(TelegramChannel|false|null $telegram = null)
    {
        $this->telegram = $telegram === null ? TelegramChannel::fromConfig() : ($telegram ?: null);
    }

    public function enabled(): bool
    {
        return $this->telegram !== null;
    }

    public function changesetSubmitted(int $changesetId): void
    {
        $changeset = FactoryLocator::get('Table')->get('Changesets')->get($changesetId);
        $items = FactoryLocator::get('Table')->get('ChangesetItems')->find()->where(['changeset_id' => $changesetId])->count();
        $checks = (new CheckRunner())->run($changesetId);
        $errors = count(array_filter($checks, fn(array $c): bool => $c['level'] === 'error'));
        $warnings = count($checks) - $errors;

        $this->send(sprintf(
            "Ready for review: \"%s\" (changeset %d) by %s.\n%d change%s, %s, %s.\n%s",
            $changeset->get('title'),
            $changesetId,
            AuthorNames::of((string)$changeset->get('author_kind'), $changeset->get('author_id')),
            $items,
            $items === 1 ? '' : 's',
            $errors === 0 ? 'no errors' : sprintf('%d error%s to fix first', $errors, $errors === 1 ? '' : 's'),
            sprintf('%d warning%s', $warnings, $warnings === 1 ? '' : 's'),
            $this->adminLink('/admin/changesets/' . $changesetId),
        ));
    }

    public function changesetPublished(int $changesetId, ?string $userId): void
    {
        $changeset = FactoryLocator::get('Table')->get('Changesets')->get($changesetId);
        $site = rtrim((string)Configure::read('Imprimatur.siteUrl'), '/');

        $this->send(sprintf(
            'Published: "%s" (changeset %d) by %s. The site is updated.%s',
            $changeset->get('title'),
            $changesetId,
            $userId === null ? 'system' : AuthorNames::of('user', $userId),
            $site === '' ? '' : "\n" . $site . '/',
        ));
    }

    /**
     * A message arrived through the site's contact form. Only its kind and a link go to Telegram:
     * the sender's name, address and words stay in Imprimatur (and the email, when configured).
     */
    public function contactMessage(int $messageId, string $subjectLabel): void
    {
        $this->send(sprintf(
            "New message through the contact form: %s.\nRead it in Messages: %s",
            $subjectLabel,
            $this->adminLink('/admin/messages/' . $messageId),
        ));
    }

    /**
     * A payment (donation, tip…) came in through Stripe. The amount and which button, never who: that stays in
     * Stripe.
     */
    public function payment(string $what, string $amount, ?string $priceKey, bool $livemode): void
    {
        $this->send(sprintf(
            "%s: %s%s%s.\nSee Payments: %s",
            $what,
            $amount,
            $priceKey === null ? '' : sprintf(' (%s)', $priceKey),
            $livemode ? '' : ', a test payment',
            $this->adminLink('/admin/payments'),
        ));
    }

    /**
     * A test message, from Settings. Unlike the others, a failure is reported to the caller.
     *
     * @throws \RuntimeException
     */
    public function test(string $who): void
    {
        if ($this->telegram === null) {
            throw new RuntimeException('Telegram isn\'t configured (TELEGRAM_BOT_TOKEN and TELEGRAM_CHAT_ID).');
        }
        $this->telegram->send(sprintf('Test from Imprimatur, sent by %s. Notifications reach this chat.', $who));
    }

    private function send(string $text): void
    {
        if ($this->telegram === null) {
            return;
        }
        try {
            $this->telegram->send($text);
        } catch (Throwable $e) {
            Log::warning('Notification not sent: ' . $e->getMessage());
        }
    }

    private function adminLink(string $path): string
    {
        $base = rtrim((string)Configure::read('Imprimatur.adminUrl'), '/');

        return $base === '' ? $path : $base . $path;
    }
}
