<?php
declare(strict_types=1);

namespace App\Contact;

use Cake\Validation\Validation;

/**
 * The contact form's fields and their rules. Everything is checked here, on the server; the
 * browser's own checks (required, maxlength, type=email) are only a convenience.
 */
final class ContactForm
{
    public const SUBJECTS = [
        'general' => 'General question',
        'privacy' => 'Privacy request (access, correction or deletion of your data)',
    ];

    public const NAME_MAX = 100;
    public const EMAIL_MAX = 254;
    public const MESSAGE_MIN = 10;
    public const MESSAGE_MAX = 5000;

    /**
     * The subjects as the form shows them, in the page's language. SUBJECTS is what the site's
     * owner reads.
     *
     * @return array<string, string>
     */
    public static function subjects(): array
    {
        return [
            'general' => __('General question'),
            'privacy' => __('Privacy request (access, correction or deletion of your data)'),
        ];
    }

    /**
     * Cleans and checks a posted form.
     *
     * @param array<string, mixed> $data The posted fields.
     * @return array{values: array{name: string, email: string, subject: string, message: string}, errors: array<string, string>}
     */
    public static function validate(array $data): array
    {
        $text = static fn(string $key): string => is_string($data[$key] ?? null) ? (string)$data[$key] : '';

        $errors = [];
        if (!mb_check_encoding($text('name') . $text('email') . $text('message'), 'UTF-8')) {
            $errors['message'] = __('The form contains characters that can\'t be read. Remove them and send again.');
        }

        $name = self::singleLine($text('name'));
        $email = self::singleLine($text('email'));
        $subject = $text('subject');
        // Line breaks normalized; other control characters (except tabs) removed.
        $message = trim((string)preg_replace(
            '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',
            '',
            str_replace(["\r\n", "\r"], "\n", $text('message')),
        ));

        if (mb_strlen($name) > self::NAME_MAX) {
            $errors['name'] = __('Your name can be at most {0} characters.', self::NAME_MAX);
        }
        if ($email === '') {
            $errors['email'] = __('Enter your email address, so we can answer.');
        } elseif (mb_strlen($email) > self::EMAIL_MAX || !Validation::email($email)) {
            $errors['email'] = __('Enter a valid email address, like name@example.com.');
        }
        if (!array_key_exists($subject, self::SUBJECTS)) {
            $errors['subject'] = __('Choose what your message is about.');
            $subject = '';
        }
        $length = mb_strlen($message);
        if (isset($errors['message'])) {
            // Unreadable text, reported above.
        } elseif ($length === 0) {
            $errors['message'] = __('Write your message.');
        } elseif ($length < self::MESSAGE_MIN) {
            $errors['message'] = __('Your message is too short: at least {0} characters.', self::MESSAGE_MIN);
        } elseif ($length > self::MESSAGE_MAX) {
            $errors['message'] = __('Your message is too long: at most {0} characters (it has {1}).', self::MESSAGE_MAX, $length);
        }

        return [
            'values' => ['name' => $name, 'email' => $email, 'subject' => $subject, 'message' => $message],
            'errors' => $errors,
        ];
    }

    /**
     * One line of text: whitespace and control characters collapsed to single spaces, so a
     * name or address can't add lines (or headers) to anything it is written into.
     */
    private static function singleLine(string $value): string
    {
        return trim((string)preg_replace('/[\s\x00-\x1F\x7F]+/u', ' ', $value));
    }
}
