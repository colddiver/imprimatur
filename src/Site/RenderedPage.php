<?php
declare(strict_types=1);

namespace App\Site;

use App\Markdown\Diagnostics;

/**
 * A rendered page and the problems found in its content.
 */
final class RenderedPage
{
    public function __construct(public readonly string $html, public readonly Diagnostics $diagnostics)
    {
    }
}
