<?php
declare(strict_types=1);

namespace App\Contact;

/**
 * What a theme's contact-form template gets (as $contactForm), besides the component's own
 * attributes: where the form posts, the spam check's addresses, the field rules, and the state
 * after a submission. Themes render the fields; the names and limits here are the contract.
 */
final class ContactFormView
{
    public const ACTION = '/_contact';
    public const CHALLENGE_URL = '/_contact/challenge';
    public const SCRIPT_URL = '/js/site/contact.js';

    /**
     * @param int $pageId The page the form is on (posted back as `page`).
     * @param bool $disabled In a preview: shown but can't be sent.
     * @param array<string, mixed>|null $state ContactResult::formState(), or a status alone.
     * @param int $retentionDays How long messages are kept (said next to the form).
     * @return array<string, mixed>
     */
    public static function data(
        int $pageId,
        bool $disabled,
        ?array $state = null,
        int $retentionDays = ContactService::DEFAULT_RETENTION_DAYS,
    ): array {
        return [
            'pageId' => $pageId,
            'action' => self::ACTION,
            'challengeUrl' => self::CHALLENGE_URL,
            'scriptUrl' => self::SCRIPT_URL,
            'honeypot' => SpamGuard::HONEYPOT,
            'disabled' => $disabled,
            'subjects' => ContactForm::subjects(),
            'limits' => [
                'name' => ContactForm::NAME_MAX,
                'email' => ContactForm::EMAIL_MAX,
                'messageMin' => ContactForm::MESSAGE_MIN,
                'messageMax' => ContactForm::MESSAGE_MAX,
            ],
            'status' => (string)($state['status'] ?? ''),
            'values' => (array)($state['values'] ?? []),
            'errors' => (array)($state['errors'] ?? []),
            'notice' => $state['notice'] ?? null,
            'retentionDays' => $retentionDays,
        ];
    }
}
