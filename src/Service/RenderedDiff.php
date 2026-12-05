<?php
declare(strict_types=1);

namespace App\Service;

use App\Markdown\MarkdownRenderer;
use App\Markdown\RenderContext;
use App\Markdown\ReviewComponentRenderer;
use App\Site\SiteState;
use DOMDocument;
use DOMNode;

/**
 * The "rendered" diff of a page for reviewers: both versions rendered to HTML, compared block
 * by block (paragraph, heading, list, component…), so a reviewer reads the change as visitors
 * will rather than as Markdown. The HTML comes from the Markdown renderer, which never lets
 * raw HTML through, so it is safe to show in the admin.
 */
final class RenderedDiff
{
    public function __construct(private readonly MarkdownRenderer $markdown = new MarkdownRenderer())
    {
    }

    /**
     * @return list<array{op: string, html: string}> op is `same`, `add` or `del`.
     */
    public function diff(?string $old, SiteState $oldState, string $new, SiteState $newState, int $changesetId): array
    {
        $before = $old === null ? [] : self::blocks($this->render($old, $oldState, ''));
        $after = self::blocks($this->render($new, $newState, '/admin/preview/' . $changesetId));

        // LineDiff aligns lines: one block per line, its own newlines kept as entities.
        $encode = fn(array $blocks): string => implode("\n", array_map(fn(string $b): string => str_replace("\n", '&#10;', $b), $blocks));
        $out = [];
        foreach (LineDiff::lines($encode($before), $encode($after)) as $line) {
            $out[] = ['op' => $line['op'], 'html' => str_replace('&#10;', "\n", $line['line'])];
        }

        return $out;
    }

    /**
     * @param string $linkBase Page links lead to the live site ('') or the changeset's preview.
     */
    private function render(string $markdown, SiteState $state, string $linkBase): string
    {
        $context = new RenderContext($state, new ReviewComponentRenderer(), linkBase: $linkBase);

        return $this->markdown->render($markdown, $context);
    }

    /**
     * The top-level elements of an HTML fragment.
     *
     * @return list<string>
     */
    public static function blocks(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }
        $doc = new DOMDocument();
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- HTML5 elements make libxml warn.
        @$doc->loadHTML('<?xml encoding="UTF-8"><body>' . $html . '</body>', LIBXML_NOERROR | LIBXML_NONET);
        $body = $doc->getElementsByTagName('body')->item(0);
        if ($body === null) {
            return [$html];
        }
        $blocks = [];
        /** @var \DOMNode $child */
        foreach ($body->childNodes as $child) {
            $markup = self::outer($doc, $child);
            if (trim($markup) !== '') {
                $blocks[] = $markup;
            }
        }

        return $blocks;
    }

    private static function outer(DOMDocument $doc, DOMNode $node): string
    {
        return (string)$doc->saveHTML($node);
    }
}
