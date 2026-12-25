<?php
declare(strict_types=1);

namespace App\Contact;

/**
 * What happened to a contact form submission, and what the form shows next.
 */
final class ContactResult
{
    public const SENT = 'sent';
    public const DROPPED = 'dropped';
    public const INVALID = 'invalid';
    public const LIMITED = 'limited';

    /**
     * @param array<string, string> $values The cleaned fields, to fill the form again.
     * @param array<string, string> $errors Per field.
     * @param string|null $notice A message for the whole form.
     */
    private function __construct(
        public readonly string $status,
        public readonly array $values = [],
        public readonly array $errors = [],
        public readonly ?string $notice = null,
    ) {
    }

    public static function sent(): self
    {
        return new self(self::SENT);
    }

    /**
     * Caught by the honeypot. Answered exactly like a message that was sent.
     */
    public static function dropped(): self
    {
        return new self(self::DROPPED);
    }

    /**
     * @param array<string, string> $values
     * @param array<string, string> $errors
     */
    public static function invalid(array $values, array $errors, ?string $notice = null): self
    {
        return new self(self::INVALID, $values, $errors, $notice ?? __('The message wasn\'t sent. Check the fields marked below.'));
    }

    /**
     * @param array<string, string> $values
     */
    public static function limited(array $values): self
    {
        return new self(
            self::LIMITED,
            $values,
            [],
            __('Too many messages from your connection in the last hour. Wait a while and send again.'),
        );
    }

    /**
     * Whether the sender is shown the "thank you".
     */
    public function looksSent(): bool
    {
        return $this->status === self::SENT || $this->status === self::DROPPED;
    }

    /**
     * The form state the theme's contact-form template reads.
     *
     * @return array{status: string, values: array<string, string>, errors: array<string, string>, notice: string|null}
     */
    public function formState(): array
    {
        return [
            'status' => $this->looksSent() ? self::SENT : $this->status,
            'values' => $this->values,
            'errors' => $this->errors,
            'notice' => $this->notice,
        ];
    }
}
