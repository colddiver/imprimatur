<?php
declare(strict_types=1);

namespace App\Markdown;

use League\CommonMark\Parser\Block\BlockStart;
use League\CommonMark\Parser\Block\BlockStartParserInterface;
use League\CommonMark\Parser\Cursor;
use League\CommonMark\Parser\MarkdownParserStateInterface;

/**
 * Recognizes `::leaf` and `:::container` opening lines.
 */
final class DirectiveStartParser implements BlockStartParserInterface
{
    public function tryStart(Cursor $cursor, MarkdownParserStateInterface $parserState): ?BlockStart
    {
        if ($cursor->isIndented() || $cursor->getNextNonSpaceCharacter() !== ':') {
            return BlockStart::none();
        }

        $line = $cursor->getRemainder();
        $opening = DirectiveSyntax::parseOpening($line);
        if ($opening === null) {
            return BlockStart::none();
        }
        $cursor->advanceToEnd();

        $leaf = $opening['fence'] === 2;
        $directive = new Directive(
            $opening['name'],
            $opening['label'],
            $opening['attributes'],
            $leaf,
            $opening['fence'],
            $opening['errors'],
        );

        return BlockStart::of(new DirectiveBlockParser($directive))->at($cursor);
    }
}
