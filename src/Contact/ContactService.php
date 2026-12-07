<?php
declare(strict_types=1);

namespace App\Contact;

use App\Notification\NotificationService;
use App\Service\SettingsService;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\Mailer\Mailer;
use Closure;
use Throwable;

/**
 * The contact form: takes a submission through the spam checks and the field rules, keeps the
 * message, and tells the site's people (Telegram, and email when SMTP_URL is set). Also deletes
 * messages after the retention period.
 *
 * What the sender sees never depends on whether their address is known anywhere: every
 * accepted (or silently dropped) message gets the same "thank you".
 */
class ContactService
{
    public const DEFAULT_RETENTION_DAYS = 90;

    private SpamGuard $guard;
    private NotificationService $notifications;
    private SettingsService $settings;
    private Closure $mailer;

    /**
     * @param \Closure|null $mailer Makes the Mailer that sends the email (tests replace it).
     */
    public function __construct(
        ?SpamGuard $guard = null,
        ?NotificationService $notifications = null,
        ?SettingsService $settings = null,
        ?Closure $mailer = null,
    ) {
        $this->guard = $guard ?? new SpamGuard();
        $this->notifications = $notifications ?? new NotificationService();
        $this->settings = $settings ?? new SettingsService();
        $this->mailer = $mailer ?? fn(): Mailer => new Mailer('default');
    }

    public function guard(): SpamGuard
    {
        return $this->guard;
    }

    /**
     * @param array<string, mixed> $data The posted form.
     * @param string $ip The sender's address (only its keyed hash is stored, for an hour).
     * @param int|null $pageId The page the form is on.
     */
    public function submit(array $data, string $ip, ?int $pageId, ?int $now = null): ContactResult
    {
        $now ??= time();
        $this->guard->purge($now);

        if (!$this->guard->allow($this->guard->clientKey($ip), $now)) {
            return ContactResult::limited(ContactForm::validate($data)['values']);
        }
        if ($this->guard->honeypotTripped($data)) {
            // Looks sent to the bot; nothing is kept or sent.
            return ContactResult::dropped();
        }

        $form = ContactForm::validate($data);
        $failure = $this->guard->verify(is_string($data['altcha'] ?? null) ? $data['altcha'] : '', $now);
        if ($failure !== null) {
            return ContactResult::invalid($form['values'], $form['errors'], $failure->message());
        }
        if ($form['errors'] !== []) {
            return ContactResult::invalid($form['values'], $form['errors']);
        }

        /** @var \Cake\ORM\Table $table */
        $table = FactoryLocator::get('Table')->get('ContactMessages');
        $message = $table->newEntity([
            'name' => $form['values']['name'] === '' ? null : $form['values']['name'],
            'email' => $form['values']['email'],
            'subject' => $form['values']['subject'],
            'message' => $form['values']['message'],
            'page_id' => $pageId,
        ]);
        $table->saveOrFail($message);

        $this->deliver($message);

        return ContactResult::sent();
    }

    /**
     * Telegram (kind and link only) and email (the whole message), as chosen in Settings and when
     * they are configured. Neither can lose the message: it is already saved, and failures are
     * only logged.
     */
    private function deliver(EntityInterface $message): void
    {
        $subject = ContactForm::SUBJECTS[(string)$message->get('subject')] ?? (string)$message->get('subject');
        $this->notifications->contactMessage((int)$message->get('id'), $subject);

        if (!$this->notifications->wants('message', 'email')) {
            return;
        }
        $to = $this->notifications->emailAddress();
        $name = (string)$message->get('name');
        $email = (string)$message->get('email');
        $admin = rtrim((string)Configure::read('Imprimatur.adminUrl'), '/');
        try {
            /** @var \Cake\Mailer\Mailer $mailer */
            $mailer = ($this->mailer)();
            $mailer
                ->setTo($to)
                ->setReplyTo($email, $name !== '' ? $name : null)
                ->setSubject(sprintf('[%s] %s', $this->settings->get('site_name'), $subject))
                ->deliver(sprintf(
                    "%s\n\nFrom: %s <%s>\nSent: %s UTC\nRead it in Imprimatur: %s/admin/messages/%d\n\n"
                    . "Reply to this email to answer the sender.\n\n-- \n%s\n",
                    $subject,
                    $name !== '' ? $name : '(no name)',
                    $email,
                    $message->get('created')?->format('Y-m-d H:i'),
                    $admin,
                    (int)$message->get('id'),
                    $message->get('message'),
                ));
        } catch (Throwable $e) {
            Log::warning(sprintf('Contact message %d not emailed: %s', (int)$message->get('id'), $e->getMessage()));
        }
    }

    public function retentionDays(): int
    {
        $days = (int)$this->settings->get('contact_retention_days');

        return $days > 0 ? $days : self::DEFAULT_RETENTION_DAYS;
    }

    /**
     * Deletes messages older than the retention period, and the spam guard's expired records.
     *
     * @return int Messages deleted.
     */
    public function purge(?int $now = null): int
    {
        $now ??= time();
        $this->guard->purge($now);

        return FactoryLocator::get('Table')->get('ContactMessages')->deleteAll([
            'created <' => DateTime::createFromTimestamp($now)->subDays($this->retentionDays()),
        ]);
    }
}
