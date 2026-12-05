<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * Problems found while rendering content. Errors block publishing; warnings don't.
 */
final class Diagnostics
{
    public const ERROR = 'error';
    public const WARNING = 'warning';

    /**
     * @var list<array{level: string, message: string}>
     */
    private array $items = [];

    public function error(string $message): void
    {
        $this->add(self::ERROR, $message);
    }

    public function warning(string $message): void
    {
        $this->add(self::WARNING, $message);
    }

    private function add(string $level, string $message): void
    {
        foreach ($this->items as $item) {
            if ($item['level'] === $level && $item['message'] === $message) {
                return;
            }
        }
        $this->items[] = ['level' => $level, 'message' => $message];
    }

    /**
     * @return list<array{level: string, message: string}>
     */
    public function all(): array
    {
        return $this->items;
    }

    public function hasErrors(): bool
    {
        foreach ($this->items as $item) {
            if ($item['level'] === self::ERROR) {
                return true;
            }
        }

        return false;
    }
}
