<?php
declare(strict_types=1);

namespace App\Markdown;

use Cake\Utility\Text;
use League\CommonMark\Environment\Environment;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\CommonMarkCoreExtension;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Inline\Image;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\MarkdownConverter;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
use League\CommonMark\Node\Inline\Newline;
use League\CommonMark\Node\Inline\Text as TextNode;
use League\CommonMark\Node\StringContainerHelper;
use League\CommonMark\Parser\MarkdownParser;

/**
 * Markdown (CommonMark + GFM) with components, to HTML.
 *
 * Raw HTML is escaped, never passed through, and unsafe link schemes are dropped, so content
 * can only produce what the parser and the theme's templates produce.
 */
final class MarkdownRenderer
{
    /**
     * Ids the themes use for their own elements; a heading never takes one of them.
     */
    private const RESERVED_IDS = '/^(content|main-menu|top|(contact|tabs|accordion|lightbox)(-.*)?)$/';

    /**
     * Parses Markdown with components, without rendering it (no links resolved, nothing
     * checked): for looking at a page's structure (App\Site\PagePatterns).
     */
    public function parse(string $markdown): Document
    {
        $environment = new Environment(['html_input' => 'escape', 'allow_unsafe_links' => false, 'max_nesting_level' => 20]);
        $environment->addExtension(new CommonMarkCoreExtension());
        $environment->addExtension(new GithubFlavoredMarkdownExtension());
        $environment->addBlockStartParser(new DirectiveStartParser(), 80);

        return (new MarkdownParser($environment))->parse($markdown);
    }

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
            // A box the theme can scroll, so a wide table doesn't push the page sideways.
            'table' => ['wrap' => ['enabled' => true, 'tag' => 'div', 'attributes' => ['class' => 'table-scroll']]],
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
     * Resolves page: links, gives ## and ### headings ids (page:<id>#anchor links, tables of
     * contents) and turns image-only paragraphs into ImageBlocks.
     */
    private function afterParse(DocumentParsedEvent $event, RenderContext $context): void
    {
        $paragraphs = [];
        $ids = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if ($node instanceof Link) {
                $url = $context->resolveLink($node->getUrl());
                $node->setUrl($url ?? '#');
            } elseif ($node instanceof Paragraph) {
                $paragraphs[] = $node;
            } elseif ($node instanceof Heading && in_array($node->getLevel(), [2, 3], true)) {
                $text = trim(StringContainerHelper::getChildText($node));
                if ($text === '') {
                    continue;
                }
                $id = Text::slug(mb_strtolower($text)) ?: 'section';
                if (preg_match(self::RESERVED_IDS, $id)) {
                    $id .= '-section';
                }
                $base = $id;
                for ($n = 2; isset($ids[$id]); $n++) {
                    $id = $base . '-' . $n;
                }
                $ids[$id] = true;
                $node->data->set('attributes/id', $id);
                if ($node->parent() instanceof Document) {
                    $context->headings[] = ['level' => $node->getLevel(), 'id' => $id, 'text' => $text];
                }
            }
        }

        foreach ($paragraphs as $paragraph) {
            $onlyImages = $paragraph->firstChild() !== null;
            foreach ($paragraph->children() as $child) {
                $blank = $child instanceof Newline || ($child instanceof TextNode && trim($child->getLiteral()) === '');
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
