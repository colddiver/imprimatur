<?php
declare(strict_types=1);

namespace App\Notification;

use App\Service\AuthorNames;
use App\Service\CheckRunner;
use App\Service\SettingsService;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Closure;
use RuntimeException;
use Throwable;

/**
 * Tells people what needs them: a changeset is ready for review, a changeset was published, a
 * message came through the contact form, a payment came in.
 *
 * Each event goes by email, to Telegram, both or neither, as chosen in Settings (one setting per
 * event, `notify_<event>`, holding the channels). Email goes to the address set there
 * (`contact_email`) when outgoing mail is configured; Telegram to the one configured chat. A
 * notification that fails is logged and never stops the action that caused it.
 */
class NotificationService
{
    /**
     * The events, by key, and what they are in Settings.
     */
    public const EVENTS = [
        'review' => 'A changeset is ready for review',
        'published' => 'A changeset is published',
        'message' => 'A message comes through the contact form',
        'payment' => 'A payment comes in, renews or clears',
    ];

    public const CHANNELS = ['email', 'telegram'];

    private ?TelegramChannel $telegram;
    private SettingsService $settings;
    private Closure $mailer;

    /**
     * @param \App\Notification\TelegramChannel|false|null $telegram null: from the configuration;
     *   false: none.
     * @param \Closure|null $mailer Makes the Mailer that sends an email (tests replace it).
     */
    public function __construct(
        TelegramChannel|false|null $telegram = null,
        ?SettingsService $settings = null,
        ?Closure $mailer = null,
    ) {
        $this->telegram = $telegram === null ? TelegramChannel::fromConfig() : ($telegram ?: null);
        $this->settings = $settings ?? new SettingsService();
        $this->mailer = $mailer ?? fn(): Mailer => new Mailer('default');
    }

    /**
     * Telegram is configured.
     */
    public function enabled(): bool
    {
        return $this->telegram !== null;
    }

    /**
     * Outgoing mail is configured (SMTP_URL).
     */
    public function mailEnabled(): bool
    {
        return (bool)Configure::read('Imprimatur.mail.enabled');
    }

    /**
     * Where notification emails go: the address set in Settings, or '' for none.
     */
    public function emailAddress(): string
    {
        return trim((string)$this->settings->get('contact_email'));
    }

    /**
     * The channels chosen in Settings for an event, whether configured or not.
     *
     * @return list<string>
     */
    public function chosen(string $event): array
    {
        $value = (string)$this->settings->get('notify_' . $event);

        return array_values(array_intersect(self::CHANNELS, array_map('trim', explode(',', $value))));
    }

    /**
     * An event goes to a channel: chosen in Settings, and the channel can send.
     */
    public function wants(string $event, string $channel): bool
    {
        if (!in_array($channel, $this->chosen($event), true)) {
            return false;
        }

        return $channel === 'telegram' ? $this->enabled() : $this->mailEnabled() && $this->emailAddress() !== '';
    }

    public function changesetSubmitted(int $changesetId): void
    {
        $changeset = FactoryLocator::get('Table')->get('Changesets')->get($changesetId);
        $items = FactoryLocator::get('Table')->get('ChangesetItems')->find()->where(['changeset_id' => $changesetId])->count();
        $checks = (new CheckRunner())->run($changesetId);
        $errors = count(array_filter($checks, fn(array $c): bool => $c['level'] === 'error'));
        $warnings = count($checks) - $errors;

        $this->send('review', sprintf('Ready for review: "%s"', $changeset->get('title')), sprintf(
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

        $this->send('published', sprintf('Published: "%s"', $changeset->get('title')), sprintf(
            'Published: "%s" (changeset %d) by %s. The site is updated.%s',
            $changeset->get('title'),
            $changesetId,
            $userId === null ? 'system' : AuthorNames::of('user', $userId),
            $site === '' ? '' : "\n" . $site . '/',
        ));
    }

    /**
     * A message arrived through the site's contact form. Only its kind and a link go to Telegram:
     * the sender's name, address and words stay in Imprimatur. Its email, which carries the whole
     * message with the sender as Reply-To, is sent by App\Contact\ContactService when
     * wants('message', 'email').
     */
    public function contactMessage(int $messageId, string $subjectLabel): void
    {
        $this->sendTelegram('message', sprintf(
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
        $this->send('payment', sprintf('%s: %s', $what, $amount), sprintf(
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

    /**
     * Sends an event to the channels chosen for it: the same text by email (with the subject) and
     * to Telegram.
     */
    private function send(string $event, string $subject, string $text): void
    {
        $this->sendTelegram($event, $text);
        if (!$this->wants($event, 'email')) {
            return;
        }
        try {
            /** @var \Cake\Mailer\Mailer $mailer */
            $mailer = ($this->mailer)();
            $mailer
                ->setTo($this->emailAddress())
                ->setSubject(sprintf('[%s] %s', $this->settings->get('site_name'), $subject))
                ->deliver($text . "\n\n-- \nNotifications are chosen in Imprimatur, Settings.\n");
        } catch (Throwable $e) {
            Log::warning(sprintf('Notification (%s) not emailed: %s', $event, $e->getMessage()));
        }
    }

    private function sendTelegram(string $event, string $text): void
    {
        if ($this->telegram === null || !$this->wants($event, 'telegram')) {
            return;
        }
        try {
            $this->telegram->send($text);
        } catch (Throwable $e) {
            Log::warning(sprintf('Notification (%s) not sent to Telegram: %s', $event, $e->getMessage()));
        }
    }

    private function adminLink(string $path): string
    {
        $base = rtrim((string)Configure::read('Imprimatur.adminUrl'), '/');

        return $base === '' ? $path : $base . $path;
    }
}
