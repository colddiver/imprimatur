<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * Renders nothing. Used when only the diagnostics of rendering are wanted (checks).
 */
final class NullComponentRenderer implements ComponentRendererInterface
{
    /**
     * @inheritDoc
     */
    public function component(string $name, array $data): string
    {
        return '';
    }

    /**
     * @inheritDoc
     */
    public function image(array $image): string
    {
        return '';
    }
}
