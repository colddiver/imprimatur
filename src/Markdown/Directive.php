<?php
declare(strict_types=1);

namespace App\Markdown;

use League\CommonMark\Node\Block\AbstractBlock;

/**
 * A component in the Markdown, written with the generic directive syntax:
 *
 *     :::name[label]{key="value"}      container: holds Markdown until a closing :::
 *     ::name[label]{key="value"}       leaf: one line, no content
 *
 * An outer container nesting another uses more colons (::::cards around :::card).
 */
final class Directive extends AbstractBlock
{
    /**
     * @param array<string, string> $attributes
     * @param list<string> $errors Syntax problems found while parsing the attributes.
     */
    public function __construct(
        public readonly string $name,
        public readonly ?string $label,
        public readonly array $attributes,
        public readonly bool $leaf,
        public readonly int $fenceLength,
        public readonly array $errors = [],
    ) {
        parent::__construct();
    }
}
