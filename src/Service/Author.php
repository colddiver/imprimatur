<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Who made a change: a person (user), an agent (bot) or the system (imports, reverts).
 */
final class Author
{
    private function __construct(public readonly string $kind, public readonly ?string $id)
    {
    }

    public static function user(string $id): self
    {
        return new self('user', $id);
    }

    public static function bot(int $id): self
    {
        return new self('bot', (string)$id);
    }

    public static function system(): self
    {
        return new self('system', null);
    }

    public function isBot(): bool
    {
        return $this->kind === 'bot';
    }

    /**
     * @return array{author_kind: string, author_id: string|null}
     */
    public function fields(): array
    {
        return ['author_kind' => $this->kind, 'author_id' => $this->id];
    }
}
