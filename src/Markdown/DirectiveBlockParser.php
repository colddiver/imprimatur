<?php
declare(strict_types=1);

namespace App\Markdown;

use League\CommonMark\Node\Block\AbstractBlock;
use League\CommonMark\Parser\Block\AbstractBlockContinueParser;
use League\CommonMark\Parser\Block\BlockContinue;
use League\CommonMark\Parser\Block\BlockContinueParserInterface;
use League\CommonMark\Parser\Cursor;

/**
 * Keeps a container directive open until its closing fence (at least as many colons as the
 * opening one). A leaf directive ends on its own line.
 */
final class DirectiveBlockParser extends AbstractBlockContinueParser
{
    public function __construct(private readonly Directive $directive)
    {
    }

    public function getBlock(): AbstractBlock
    {
        return $this->directive;
    }

    public function isContainer(): bool
    {
        return !$this->directive->leaf;
    }

    public function canContain(AbstractBlock $childBlock): bool
    {
        return !$this->directive->leaf;
    }

    public function tryContinue(Cursor $cursor, BlockContinueParserInterface $activeBlockParser): ?BlockContinue
    {
        if ($this->directive->leaf) {
            return BlockContinue::none();
        }
        if (!$cursor->isIndented() && DirectiveSyntax::isClosing($cursor->getRemainder(), $this->directive->fenceLength)) {
            $cursor->advanceToEnd();

            return BlockContinue::finished();
        }

        return BlockContinue::at($cursor);
    }
}
