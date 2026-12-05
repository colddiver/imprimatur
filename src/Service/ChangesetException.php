<?php
declare(strict_types=1);

namespace App\Service;

use RuntimeException;

/**
 * A changeset operation that isn't allowed (closed changeset, invalid data, conflict). The
 * message is safe to show to the person or agent that asked.
 */
class ChangesetException extends RuntimeException
{
    /**
     * @param array<string, mixed> $errors Validation errors by field, when there are any.
     */
    public function __construct(string $message, public readonly array $errors = [])
    {
        parent::__construct($message);
    }
}
