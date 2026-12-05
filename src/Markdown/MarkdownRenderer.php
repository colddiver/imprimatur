<?php
declare(strict_types=1);

namespace App\Markdown;

use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text;

/**
 * Markdown (CommonMark + GFM) with components, to HTML.
 *
 * Raw HTML is escaped, never passed through, and unsafe link schemes are dropped, so content
 * can only produce what the parser and the theme's templates produce.
 */
final class MarkdownRenderer
{
    /**
     * Renders Markdown. Problems are added to $context->diagnostics.
     */
    public function render(string $markdown, RenderContext $context): string
    {
        $environment = new Environment([
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'renderer' => ['soft_break' => "\n"],
        ]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());

        $renderers = new ContentRenderers($context);
        $environment->addBlockStartParser(new DirectiveStartParser(), 80);
        $environment->addRenderer(Directive::class, $renderers);
        $environment->addRenderer(ImageBlock::class, $renderers);
        $environment->addRenderer(Image::class, $renderers, 10);

        $environment->addEventListener(
            DocumentParsedEvent::class,
            function (DocumentParsedEvent $event) use ($context): void {
                $this->afterParse($event, $context);
            },
        );

        return (string)(new MarkdownConverter($environment))->convert($markdown);
    }

    /**
     * Resolves page: links and turns image-only paragraphs into ImageBlocks.
     */
    private function afterParse(DocumentParsedEvent $event, RenderContext $context): void
    {
        $paragraphs = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Link) {
                $url = $context->resolveLink($node->getUrl());
                $node->setUrl($url ?? '#');
            } elseif ($node instanceof Paragraph) {
                $paragraphs[] = $node;
            }
        }

        foreach ($paragraphs as $paragraph) {
            $onlyImages = $paragraph->firstChild() !== null;
            foreach ($paragraph->children() as $child) {
                $blank = $child instanceof Newline || ($child instanceof Text && trim($child->getLiteral()) === '');
                if (!$child instanceof Image && !$blank) {
                    $onlyImages = false;
                    break;
                }
            }
            if (!$onlyImages) {
                continue;
            }
            $block = new ImageBlock();
            foreach ($paragraph->children() as $child) {
                if ($child instanceof Image) {
                    $block->appendChild($child);
                }
            }
            $paragraph->replaceWith($block);
        }
    }
}
