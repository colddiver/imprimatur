<?php
declare(strict_types=1);

namespace App\Markdown;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * A paragraph that held nothing but images. Rendered without the <p>, so a theme can emit
 * <figure> elements (which can't sit inside a paragraph).
 */
final class ImageBlock extends AbstractBlock
{
}
