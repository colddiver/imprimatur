<?php
declare(strict_types=1);

namespace App\Test\TestCase\Site;

use App\Site\SiteNode;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Theme\ThemeRegistry;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * A guide's pages in reading order, the pages before and after one, and the manual layout that
 * shows them in the Bootstrap theme.
 */
class SiteRendererGuideTest extends TestCase
{
    private function state(): SiteState
    {
        $node = fn(int $id, ?int $parent, int $position, string $slug, string $layout, string $body = 'Text.'): SiteNode => new SiteNode(
            $id,
            'page',
            $parent,
            $position,
            $id,
            ucfirst(str_replace('-', ' ', $slug)),
            $slug,
            $body,
            null,
            null,
            $layout,
            null,
            null,
            [],
            false,
        );

        // Apps (default) › Guide (manual) › Start, Search › Patterns, Share; and Solo (manual) alone.
        return new SiteState(
            [
                1 => $node(1, null, 0, 'apps', 'default'),
                2 => $node(2, 1, 0, 'guide', 'manual'),
                3 => $node(3, 2, 0, 'start', 'manual'),
                4 => $node(4, 2, 1, 'search', 'manual', "Intro.\n\n## Before you start\n\nA.\n\n### Detail\n\nB.\n\n## Step by step\n\nC."),
                5 => $node(5, 4, 0, 'patterns', 'manual'),
                6 => $node(6, 2, 2, 'share', 'manual'),
                7 => $node(7, null, 1, 'solo', 'manual'),
            ],
            [],
            [],
        );
    }

    public function testAGuideIsReadDepthFirstFromItsTopPage(): void
    {
        $state = $this->state();
        $guide = (new SiteRenderer())->guide($state, $state->node(5) ?? $this->fail());
        $this->assertNotNull($guide);
        // The top page is the highest one with the same layout: "apps" (default) isn't part of it.
        $this->assertSame('Guide', $guide['title']);
        $this->assertSame('/apps/guide/', $guide['url']);
        $this->assertSame(
            [['Guide', 0], ['Start', 1], ['Search', 1], ['Patterns', 2], ['Share', 1]],
            array_map(fn(array $p): array => [$p['title'], $p['depth']], $guide['pages']),
        );
        $this->assertSame(['Patterns'], array_column(array_filter($guide['pages'], fn(array $p): bool => $p['current']), 'title'));
        $this->assertSame(['title' => 'Search', 'url' => '/apps/guide/search/'], $guide['previous']);
        $this->assertSame(['title' => 'Share', 'url' => '/apps/guide/share/'], $guide['next']);
    }

    public function testFirstAndLastPagesAndLonePages(): void
    {
        $state = $this->state();
        $renderer = new SiteRenderer();
        $first = $renderer->guide($state, $state->node(2) ?? $this->fail(), '/admin/preview/9');
        $this->assertNull($first['previous'] ?? null);
        $this->assertSame('/admin/preview/9/apps/guide/start/', $first['next']['url'] ?? null);
        $this->assertNull($renderer->guide($state, $state->node(6) ?? $this->fail())['next'] ?? null);
        $this->assertNull($renderer->guide($state, $state->node(7) ?? $this->fail()));
    }

    public function testManualLayoutShowsTheGuideAndThePagesSections(): void
    {
        $state = $this->state();
        $page = (new SiteRenderer(theme: ThemeRegistry::get('bootstrap')))->page($state, $state->node(4) ?? $this->fail());
        $this->assertSame([], $page->diagnostics->all());
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page->html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $this->assertSame(1, $xpath->query('//main[contains(@class, "layout-manual")]')?->length);
        $titles = [];
        foreach ($xpath->query('//ul[contains(@class, "manual-pages")]/li/a') ?: [] as $a) {
            $titles[] = trim($a->textContent);
        }
        $this->assertSame(['Guide', 'Start', 'Search', 'Patterns', 'Share'], $titles);
        $current = $xpath->query('//a[@aria-current="page"]')?->item(0);
        $this->assertSame('Search', trim((string)$current?->textContent));
        // Under the current page, its ## sections (not ###), linked to the headings' ids.
        $sections = [];
        foreach ($xpath->query('//li[contains(@class, "manual-current")]//ul[contains(@class, "manual-sections")]/li/a') ?: [] as $a) {
            $sections[] = $a instanceof DOMElement ? $a->getAttribute('href') : '';
        }
        $this->assertSame(['#before-you-start', '#step-by-step'], $sections);
        $this->assertSame(1, $xpath->query('//h2[@id="before-you-start"]')?->length);
        // Previous and next.
        $this->assertSame('/apps/guide/start/', $xpath->query('//a[@rel="prev"]/@href')?->item(0)?->nodeValue);
        $this->assertSame('/apps/guide/search/patterns/', $xpath->query('//a[@rel="next"]/@href')?->item(0)?->nodeValue);
    }
}
