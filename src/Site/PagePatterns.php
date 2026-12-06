<?php
declare(strict_types=1);

namespace App\Site;

use App\Markdown\Directive;
use League\CommonMark\Extension\CommonMark\Node\Block\Heading;
use League\CommonMark\Extension\CommonMark\Node\Block\ListBlock;
use League\CommonMark\Extension\CommonMark\Node\Inline\Link;
use League\CommonMark\Node\Block\Document;
use League\CommonMark\Node\Block\Paragraph;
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
 * @phpstan-type Section array{heading: string, required: bool, app_only?: bool, component?: string, list?: bool, page_link?: bool, says: string}
 * @phpstan-type Intro array{max: int, components: list<string>, says: string}
 * @phpstan-type App array{button_mentions: list<string>, says: string}
 * @phpstan-type Pattern array{title: string, description: string, layout: string, opens_with: array{component: string, attribute: string}, intro: Intro, sections: list<Section>, others_after: string, app: App, markdown: string}
 */
final class PagePatterns
{
    /**
     * Between the opening and the first section, a short `intro`: at most `max` paragraphs or the
     * listed components (a callout warning that the app is a research project, say).
     *
     * Each standard section is a `## heading`, in this order; `required` ones must be there, the
     * others only when there is something to put in them, and `app_only` ones are required only
     * of an App Store app. What a section must hold: a `component`, a `list`, or a `page_link`.
     * Any other section (a quick start, open source, references…) may come anywhere after the
     * section named by `others_after`.
     *
     * A page is an App Store app when a button in its opening says so (`app`: its label or address
     * mentions one of `button_mentions`): the download button a visitor sees. Self-hosted software
     * has a "Source on GitHub" or "Visit" button instead, and needs no App Store requirements or
     * privacy section.
     *
     * @var array<string, array<string, mixed>>
     * @phpstan-var array<string, Pattern>
     */
    public const PATTERNS = [
        'product' => [
            'title' => 'App or product page',
            'description' => 'An app or product: a hero with its icon, name, tagline and button (download, or the source '
                . 'for self-hosted software), an optional short intro, then its features, screenshots, requirements '
                . 'and privacy (both required for an App Store app), and any other sections after the features. '
                . 'User guides and manuals are its subpages.',
            'layout' => 'landing',
            'opens_with' => ['component' => 'hero', 'attribute' => 'icon'],
            'intro' => ['max' => 3, 'components' => ['callout'], 'says' => 'up to 3 paragraphs or callouts'],
            'sections' => [
                ['heading' => 'What it is', 'required' => false, 'says' => 'a longer introduction, when the intro isn\'t enough'],
                ['heading' => 'Features', 'required' => true, 'component' => 'cards', 'says' => 'one card per feature'],
                ['heading' => 'Screenshots', 'required' => false, 'component' => 'gallery', 'says' => 'a gallery of screenshots'],
                ['heading' => 'Requirements', 'required' => true, 'app_only' => true, 'list' => true, 'says' => 'a short list'],
                ['heading' => 'Privacy', 'required' => true, 'app_only' => true, 'page_link' => true,
                    'says' => 'a link to the privacy policy page'],
            ],
            'others_after' => 'Features',
            'app' => ['button_mentions' => ['App Store', 'apps.apple.com'], 'says' => 'its hero button mentions the App Store'],
            'markdown' => <<<'MD'
                :::hero{icon="media:APP-icon"}
                # App name

                One line on what the app does.

                ::button[Download on the App Store]{disabled}
                :::

                An optional short intro: a paragraph or two on who it is for.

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

                ## Open source

                Any other section goes after the features: a quick start, the source, references.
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

        // The page after its opening, cut at its ## headings: the intro before the first, then
        // the headings' texts and what each holds.
        $opener = $pattern['opens_with']['component'];
        $intro = [];
        $titles = [];
        $bodies = [];
        for ($node = $hero?->next(); $node !== null; $node = $node->next()) {
            if ($node instanceof Heading && $node->getLevel() === 2) {
                $titles[] = trim(StringContainerHelper::getChildText($node));
                $bodies[] = [];
            } elseif ($titles !== []) {
                $bodies[count($bodies) - 1][] = $node;
            } else {
                $intro[] = $node;
            }
        }
        $allowed = $pattern['intro']['components'];
        $introOk = count($intro) <= $pattern['intro']['max'] && self::all(
            $intro,
            fn(Node $n): bool => $n instanceof Paragraph || ($n instanceof Directive && in_array($n->name, $allowed, true)),
        );
        if (!$introOk) {
            $problems[] = sprintf(
                '%s: between the %s and the first section goes only a short intro (%s); put the rest in a section.',
                $name,
                $opener,
                $pattern['intro']['says'],
            );
        }

        $order = implode(', ', $headings);
        $lower = array_map('mb_strtolower', $headings);
        $othersAfter = (int)array_search(mb_strtolower($pattern['others_after']), $lower, true);
        // Without that section at all, its absence is the problem, not what comes before it.
        $hasOthersAfter = in_array(mb_strtolower($pattern['others_after']), array_map('mb_strtolower', $titles), true);
        $last = -1;
        $seen = [];
        foreach ($titles as $i => $title) {
            $index = array_search(mb_strtolower($title), $lower, true);
            if ($index === false) {
                // Another section: welcome after its place, not before.
                if ($hasOthersAfter && !isset($seen[$othersAfter])) {
                    $problems[] = sprintf(
                        '%s: "## %s" comes before "## %s"; other sections go after it (the order is %s).',
                        $name,
                        $title,
                        $pattern['others_after'],
                        $order,
                    );
                }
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
        $isApp = $hero !== null && self::isApp($hero, $pattern['app']['button_mentions']);
        foreach ($pattern['sections'] as $index => $spec) {
            if (!$spec['required'] || isset($seen[$index]) || (!empty($spec['app_only']) && !$isApp)) {
                continue;
            }
            $problems[] = sprintf(
                '%s: "## %s" is missing (%s)%s.',
                $name,
                $spec['heading'],
                $spec['says'],
                empty($spec['app_only']) ? '' : '; an App Store app needs it',
            );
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
            'intro' => $p['intro']['says'],
            'sections' => array_map(
                fn(array $s): array => [
                    'heading' => $s['heading'],
                    'required' => !$s['required'] ? false : (empty($s['app_only']) ? true : 'for an App Store app'),
                    'holds' => $s['says'],
                ],
                $p['sections'],
            ),
            'other_sections' => 'any, after ' . $p['others_after'],
            'app_store_app_when' => $p['app']['says'],
            'markdown' => $p['markdown'],
        ], self::PATTERNS);
    }

    /**
     * Whether a button in the page's opening mentions the App Store (label or address).
     *
     * @param list<string> $mentions
     */
    private static function isApp(Node $opening, array $mentions): bool
    {
        return self::contains($opening, function (Node $n) use ($mentions): bool {
            if (!$n instanceof Directive || $n->name !== 'button') {
                return false;
            }
            $said = mb_strtolower(($n->label ?? '') . ' ' . ($n->attributes['href'] ?? ''));
            foreach ($mentions as $mention) {
                if (str_contains($said, mb_strtolower($mention))) {
                    return true;
                }
            }

            return false;
        });
    }

    /**
     * @param list<\League\CommonMark\Node\Node> $nodes
     * @param callable(\League\CommonMark\Node\Node): bool $test
     */
    private static function all(array $nodes, callable $test): bool
    {
        foreach ($nodes as $node) {
            if (!$test($node)) {
                return false;
            }
        }

        return true;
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
