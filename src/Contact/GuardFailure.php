<?php
declare(strict_types=1);

namespace App\Contact;

/**
 * Why the proof of work posted with a contact form wasn't accepted.
 */
enum GuardFailure: string
{
    case Missing = 'missing';
    case Invalid = 'invalid';
    case Expired = 'expired';
    case TooFast = 'too_fast';
    case Replayed = 'replayed';

    /**
     * What the person sees above the form. Their text is kept, so they only send it again.
     */
    public function message(): string
    {
        return match ($this) {
            self::Missing => __('The spam check didn\'t run. It needs JavaScript: turn it on for this site, '
                . 'wait for “Verified” (or a tick) under the message, and send again.'),
            self::Expired => __('The spam check expired while the form was open. Send again; it takes a second.'),
            self::TooFast => __('That was quicker than a person can fill in the form. Check your message and send again.'),
            self::Invalid, self::Replayed => __(
                'The spam check didn\'t pass. Send again; if it keeps failing, reload the page.',
            ),
        };
    }
}
