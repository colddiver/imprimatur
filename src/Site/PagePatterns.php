<?php
declare(strict_types=1);

namespace App\Site;

use App\Markdown\Directive;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Node;
use League\CommonMark\Node\StringContainerHelper;

/**
 * Page patterns: the structure a kind of page always has, as data. An agent starts such a page
 * from the pattern's Markdown (GET /api/site, "patterns"), a person from Admin → Pages → New page
 * ("Start from"), and the checks before publishing warn when a page drifts from it.
 *
 * Pages don't record their pattern: a pattern recognises its pages by how they open (`opens_with`:
 * the product page by a hero with an app icon), so every such page is checked.
 *
 * @phpstan-type Section array{heading: string, required: bool, component?: string, list?: bool, page_link?: bool, says: string}
 * @phpstan-type Pattern array{title: string, description: string, layout: string, opens_with: array{component: string, attribute: string}, sections: list<Section>, markdown: string}
 */
final class PagePatterns
{
    /**
     * Each section is a `## heading`, in this order; `required` ones must be there, the others
     * only when there is something to put in them. What a section must hold: a `component`, a
     * `list`, or a `link` to another page.
     *
     * @var array<string, array<string, mixed>>
     * @phpstan-var array<string, Pattern>
     */
    public const PATTERNS = [
        'product' => [
            'title' => 'App or product page',
            'description' => 'An app or product: a hero with its icon, name, tagline and download button, then its features, '
                . 'screenshots, requirements and privacy. User guides and manuals are its subpages.',
            'layout' => 'landing',
            'opens_with' => ['component' => 'hero', 'attribute' => 'icon'],
            'sections' => [
                ['heading' => 'Features', 'required' => true, 'component' => 'cards', 'says' => 'one card per feature'],
                ['heading' => 'Screenshots', 'required' => false, 'component' => 'gallery', 'says' => 'a gallery of screenshots'],
                ['heading' => 'Requirements', 'required' => true, 'list' => true, 'says' => 'a short list'],
                ['heading' => 'Privacy', 'required' => true, 'page_link' => true, 'says' => 'a link to the privacy policy page'],
            ],
            'markdown' => <<<'MD'
                :::hero{icon="media:APP-icon"}
                # App name

                One line on what the app does.

                ::button[Download on the App Store]{disabled}
                :::

                ## Features

                ::::cards{columns=3}
                :::card[First feature]
                One or two sentences on what it does for the reader.
                :::

                :::card[Second feature]
                One or two sentences.
                :::

                :::card[Third feature]
                One or two sentences.
                :::
                ::::

                ## Screenshots

                :::gallery{columns=3}
                ![What the screenshot shows](media:APP-screenshot)
                :::

                ## Requirements

                - iPhone or iPad with iOS 18 or later

                ## Privacy

                What the app collects, in a sentence or two. See the [privacy policy](page:PRIVACY-PAGE-ID).
                MD,
        ],
    ];

    /**
     * @phpstan-return Pattern|null
     */
    public static function get(string $key): ?array
    {
        return self::PATTERNS[$key] ?? null;
    }

    /**
     * The pattern a page follows, recognised by how it opens; null for none.
     */
    public static function recognise(Document $document): ?string
    {
        $first = $document->firstChild();
        foreach (self::PATTERNS as $key => $pattern) {
            $opens = $pattern['opens_with'];
            $opensLikeIt = $first instanceof Directive && $first->name === $opens['component'];
            if ($opensLikeIt && isset($first->attributes[$opens['attribute']])) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Where a page drifts from its pattern, in words for the person or agent fixing it. Nothing
     * for a page that follows none.
     *
     * @return list<string>
     */
    public static function check(Document $document, string $layout): array
    {
        $key = self::recognise($document);
        if ($key === null) {
            return [];
        }
        $pattern = self::get($key);
        if ($pattern === null) {
            return [];
        }
        $name = $pattern['title'];
        $problems = [];
        $headings = array_column($pattern['sections'], 'heading');

        if ($layout !== $pattern['layout']) {
            $problems[] = sprintf('%s: use the "%s" layout.', $name, $pattern['layout']);
        }
        $hero = $document->firstChild();
        if ($hero !== null && !self::contains($hero, fn(Node $n): bool => $n instanceof Heading && $n->getLevel() === 1)) {
            $problems[] = sprintf('%s: the %s needs the name as its "# " heading.', $name, $pattern['opens_with']['component']);
        }

        // The page after its opening, cut at its ## headings: their texts, and what each holds.
        $opener = $pattern['opens_with']['component'];
        $titles = [];
        $bodies = [];
        for ($node = $hero?->next(); $node !== null; $node = $node->next()) {
            if ($node instanceof Heading && $node->getLevel() === 2) {
                $titles[] = trim(StringContainerHelper::getChildText($node));
                $bodies[] = [];
            } elseif ($titles !== []) {
                $bodies[count($bodies) - 1][] = $node;
            } elseif (!isset($stray)) {
                $stray = true;
                $problems[] = sprintf(
                    '%s: nothing goes between the %s and "## %s"; put it in the %s or in a section.',
                    $name,
                    $opener,
                    $headings[0],
                    $opener,
                );
            }
        }

        $order = implode(', ', $headings);
        $lower = array_map('mb_strtolower', $headings);
        $last = -1;
        $seen = [];
        foreach ($titles as $i => $title) {
            $index = array_search(mb_strtolower($title), $lower, true);
            if ($index === false) {
                $problems[] = sprintf('%s: "## %s" isn\'t one of its sections (%s).', $name, $title, $order);
                continue;
            }
            if (isset($seen[$index])) {
                $problems[] = sprintf('%s: "## %s" appears twice.', $name, $headings[$index]);
                continue;
            }
            if ($index < $last) {
                $problems[] = sprintf(
                    '%s: "## %s" comes before "## %s"; keep the order %s.',
                    $name,
                    $headings[$index],
                    $headings[$last],
                    $order,
                );
            }
            $seen[$index] = true;
            $last = max($last, $index);

            $spec = $pattern['sections'][$index];
            $body = $bodies[$i];
            if (isset($spec['component'])) {
                $component = $spec['component'];
                $holds = self::any($body, fn(Node $n): bool => $n instanceof Directive && $n->name === $component);
            } elseif (!empty($spec['list'])) {
                $holds = self::any($body, fn(Node $n): bool => $n instanceof ListBlock);
            } elseif (!empty($spec['page_link'])) {
                $holds = self::any($body, fn(Node $n): bool => $n instanceof Link && str_starts_with($n->getUrl(), 'page:'));
            } else {
                $holds = true;
            }
            if (!$holds) {
                $problems[] = sprintf('%s: "## %s" should hold %s.', $name, $spec['heading'], $spec['says']);
            }
        }
        foreach ($pattern['sections'] as $index => $spec) {
            if ($spec['required'] && !isset($seen[$index])) {
                $problems[] = sprintf('%s: "## %s" is missing (%s).', $name, $spec['heading'], $spec['says']);
            }
        }

        return $problems;
    }

    /**
     * What the agent API gives: each pattern without its recognising rule.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function forApi(): array
    {
        return array_map(fn(array $p): array => [
            'title' => $p['title'],
            'description' => $p['description'],
            'layout' => $p['layout'],
            'sections' => array_map(
                fn(array $s): array => ['heading' => $s['heading'], 'required' => $s['required'], 'holds' => $s['says']],
                $p['sections'],
            ),
            'markdown' => $p['markdown'],
        ], self::PATTERNS);
    }

    /**
     * @param list<\League\CommonMark\Node\Node> $nodes
     * @param callable(\League\CommonMark\Node\Node): bool $test
     */
    private static function any(array $nodes, callable $test): bool
    {
        foreach ($nodes as $node) {
            if (self::contains($node, $test)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param callable(\League\CommonMark\Node\Node): bool $test
     */
    private static function contains(Node $node, callable $test): bool
    {
        foreach ($node->iterator() as $inner) {
            if ($test($inner)) {
                return true;
            }
        }

        return false;
    }
}
