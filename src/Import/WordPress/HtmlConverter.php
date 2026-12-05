<?php
declare(strict_types=1);

namespace App\Import\WordPress;

use Closure;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use League\HTMLToMarkdown\Converter\TableConverter;
use League\HTMLToMarkdown\HtmlConverter as LeagueConverter;

/**
 * Turns WordPress page HTML (block editor output) into Imprimatur Markdown.
 *
 * Images become media references (the caller downloads them), button blocks become `::button`,
 * galleries `:::gallery`, links to the old site's pages become `page:ID`. Layout wrappers
 * (columns, groups) and every class and style are dropped: the theme decides the look. Embeds,
 * forms and anything else that can't be carried over leave a [TO CONFIRM: …] marker, which
 * blocks publishing until a person looks at it.
 */
final class HtmlConverter
{
    /**
     * @var array<string, string> Placeholder => Markdown, swapped in after conversion.
     */
    private array $blocks = [];

    /**
     * @var list<string>
     */
    private array $notes = [];

    /**
     * @param \Closure(string): ?int $resolvePage Old URL => page id, or null if it isn't an imported page.
     * @param \Closure(string, string, ?string): ?string $importImage (src, alt, caption) => media name, or null.
     */
    public function __construct(
        private readonly Closure $resolvePage,
        private readonly Closure $importImage,
    ) {
    }

    /**
     * @return array{markdown: string, notes: list<string>}
     */
    public function convert(string $html): array
    {
        $this->blocks = [];
        $this->notes = [];

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $wrapped = '<?xml encoding="utf-8"?><div id="imp-root">' . $html . '</div>';
        $dom->loadHTML($wrapped, LIBXML_NONET | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        foreach ($this->nodes($xpath, '//comment()') as $comment) {
            $comment->parentNode?->removeChild($comment);
        }
        foreach ($this->nodes($xpath, '//script|//style|//noscript') as $node) {
            $node->parentNode?->removeChild($node);
        }
        foreach ($this->nodes($xpath, '//form') as $form) {
            $this->replaceWithBlock($form, '[TO CONFIRM: a form was here on the old site; forms are not imported]');
            $this->notes[] = 'A form was not imported.';
        }
        $embeds = '//iframe|//figure[contains(@class,"wp-block-embed")]|//video|//audio|//object|//embed';
        foreach ($this->nodes($xpath, $embeds) as $embed) {
            if (!$embed->parentNode) {
                continue;
            }
            $url = $this->embedUrl($embed);
            $this->replaceWithBlock($embed, sprintf('[TO CONFIRM: embedded content%s]', $url !== '' ? ' from ' . $url : ''));
            $this->notes[] = 'Embedded content was not imported' . ($url !== '' ? ': ' . $url : '') . '.';
        }

        // Galleries before single images, so their images stay together.
        foreach ($this->nodes($xpath, '//*[contains(@class,"wp-block-gallery")]') as $gallery) {
            if (!$gallery instanceof DOMElement || !$gallery->parentNode) {
                continue;
            }
            $lines = [];
            foreach (iterator_to_array($gallery->getElementsByTagName('img')) as $img) {
                $line = $this->imageMarkdown($img, $this->captionFor($img));
                if ($line !== null) {
                    $lines[] = $line;
                }
            }
            $this->replaceWithBlock($gallery, $lines ? ":::gallery\n" . implode("\n", $lines) . "\n:::" : '');
        }
        foreach ($this->nodes($xpath, '//figure[.//img]') as $figure) {
            if (!$figure instanceof DOMElement || !$figure->parentNode) {
                continue;
            }
            $img = $figure->getElementsByTagName('img')->item(0);
            $markdown = $img === null ? null : $this->imageMarkdown($img, $this->captionFor($img));
            $this->replaceWithBlock($figure, $markdown ?? '');
        }
        foreach (iterator_to_array($dom->getElementsByTagName('img')) as $img) {
            if (!$img->parentNode) {
                continue;
            }
            $this->replaceWithBlock($img, $this->imageMarkdown($img, null) ?? '');
        }

        foreach ($this->nodes($xpath, '//a[contains(@class,"wp-block-button__link")]') as $button) {
            if (!$button instanceof DOMElement || !$button->parentNode) {
                continue;
            }
            $href = $this->link($button->getAttribute('href'));
            $text = trim(preg_replace('/\s+/u', ' ', $button->textContent) ?? '');
            $this->replaceWithBlock($button, $href !== null && $text !== ''
                ? sprintf('::button[%s]{href="%s"}', str_replace([']', '"'], ['', ''], $text), $href)
                : $text);
        }
        foreach (iterator_to_array($dom->getElementsByTagName('a')) as $a) {
            $href = $this->link($a->getAttribute('href'));
            foreach (iterator_to_array($a->attributes ?? []) as $attribute) {
                $a->removeAttribute($attribute->nodeName);
            }
            if ($href === null) {
                $this->unwrap($a);
            } else {
                $a->setAttribute('href', $href);
            }
        }

        $root = $dom->getElementById('imp-root');
        $inner = '';
        foreach ($root === null ? [] : iterator_to_array($root->childNodes) as $child) {
            $inner .= $dom->saveHTML($child);
        }

        $converter = new LeagueConverter([
            'strip_tags' => true,
            'header_style' => 'atx',
            'remove_nodes' => 'script style',
            'hard_break' => false,
            'strip_placeholder_links' => true,
        ]);
        $converter->getEnvironment()->addConverter(new TableConverter());
        $markdown = $converter->convert($inner);

        $markdown = strtr($markdown, $this->blocks);
        $markdown = str_replace("\u{00A0}", ' ', $markdown);
        $markdown = (string)preg_replace('/[ \t]+$/m', '', $markdown);
        $markdown = (string)preg_replace("/\n{3,}/", "\n\n", $markdown);

        return ['markdown' => trim($markdown) . "\n", 'notes' => array_values(array_unique($this->notes))];
    }

    /**
     * The nodes an XPath query matches, as a list that stays valid while the document changes.
     *
     * @return list<\DOMNode>
     */
    private function nodes(DOMXPath $xpath, string $query): array
    {
        $list = $xpath->query($query);
        $out = [];
        if ($list !== false) {
            foreach ($list as $node) {
                if ($node instanceof DOMNode) {
                    $out[] = $node;
                }
            }
        }

        return $out;
    }

    private function imageMarkdown(DOMElement $img, ?string $caption): ?string
    {
        $src = $this->bestSource($img);
        if ($src === '') {
            return null;
        }
        $alt = trim($img->getAttribute('alt'));
        $name = ($this->importImage)($src, $alt !== '' ? $alt : (string)$caption, $caption);
        if ($name === null) {
            $this->notes[] = 'An image could not be imported: ' . $src;

            return sprintf('[TO CONFIRM: image %s could not be imported]', $src);
        }
        $alt = $alt !== '' ? $alt : (string)$caption;
        $title = $caption !== null && $caption !== '' ? sprintf(' "%s"', str_replace('"', "'", $caption)) : '';

        return sprintf('![%s](media:%s%s)', str_replace([']', '['], '', $alt), $name, $title);
    }

    /**
     * The largest version of an image: the srcset's widest candidate, or src.
     */
    private function bestSource(DOMElement $img): string
    {
        $best = trim($img->getAttribute('src'));
        $bestWidth = (int)$img->getAttribute('width');
        foreach (explode(',', $img->getAttribute('srcset')) as $candidate) {
            if (preg_match('/^\s*(\S+)\s+(\d+)w\s*$/', $candidate, $m) && (int)$m[2] > $bestWidth) {
                $best = $m[1];
                $bestWidth = (int)$m[2];
            }
        }

        return $best;
    }

    private function captionFor(DOMElement $img): ?string
    {
        for ($node = $img->parentNode; $node instanceof DOMElement; $node = $node->parentNode) {
            if ($node->nodeName === 'figure') {
                foreach ($node->getElementsByTagName('figcaption') as $caption) {
                    $text = trim(preg_replace('/\s+/u', ' ', $caption->textContent) ?? '');

                    return $text !== '' ? $text : null;
                }

                return null;
            }
        }

        return null;
    }

    /**
     * A link target Imprimatur accepts: page:ID for the old site's pages, http(s) or mailto
     * otherwise. Null drops the link and keeps its text.
     */
    private function link(string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#')) {
            return $href === '' ? null : $href;
        }
        $page = ($this->resolvePage)($href);
        if ($page !== null) {
            $fragment = parse_url($href, PHP_URL_FRAGMENT);

            return 'page:' . $page . (is_string($fragment) && preg_match('/^[A-Za-z0-9_-]+$/', $fragment) ? '#' . $fragment : '');
        }
        if (preg_match('#^(https?://|mailto:)#i', $href)) {
            return $href;
        }
        $this->notes[] = 'A link was dropped (not a page of the site or an http(s) address): ' . $href;

        return null;
    }

    private function embedUrl(DOMNode $node): string
    {
        if ($node instanceof DOMElement) {
            foreach (['src', 'data'] as $attribute) {
                if ($node->getAttribute($attribute) !== '') {
                    return $node->getAttribute($attribute);
                }
            }
            foreach ($node->getElementsByTagName('iframe') as $iframe) {
                return $iframe->getAttribute('src');
            }
            if (preg_match('#https?://\S+#', $node->textContent, $m)) {
                return $m[0];
            }
        }

        return '';
    }

    /**
     * Replaces a node by a placeholder paragraph that becomes $markdown after conversion.
     */
    private function replaceWithBlock(DOMNode $node, string $markdown): void
    {
        $document = $node->ownerDocument;
        if ($document === null || $node->parentNode === null) {
            return;
        }
        if ($markdown === '') {
            $node->parentNode->removeChild($node);

            return;
        }
        $key = 'IMPRIMATURBLOCK' . count($this->blocks) . 'X';
        $this->blocks[$key] = $markdown;
        $paragraph = $document->createElement('p', $key);
        $node->parentNode->replaceChild($paragraph, $node);
    }

    private function unwrap(DOMNode $node): void
    {
        $parent = $node->parentNode;
        if ($parent === null) {
            return;
        }
        while ($node->firstChild !== null) {
            $parent->insertBefore($node->firstChild, $node);
        }
        $parent->removeChild($node);
    }
}
