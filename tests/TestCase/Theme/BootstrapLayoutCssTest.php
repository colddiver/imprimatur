<?php
declare(strict_types=1);

namespace App\Test\TestCase\Theme;

use App\Theme\ThemeRegistry;
use PHPUnit\Framework\TestCase;

/**
 * The bootstrap theme's layouts keep the list of subpages (rendered after .content, outside it)
 * in the same column as the page's text. On the landing layout, which has no container, it once
 * spanned the whole window and hung out under the hero's left half (0.3.1). Also the hero's own
 * margins, which pulled landing pages up over the header.
 */
class BootstrapLayoutCssTest extends TestCase
{
    /**
     * @return array<string, string> Declarations by selector (later rules win, as in the browser).
     */
    private function rules(): array
    {
        $css = (string)file_get_contents(ThemeRegistry::get('bootstrap')->path . 'webroot/css/theme.css');
        $css = (string)preg_replace('#/\*.*?\*/#s', '', $css);
        $rules = [];
        preg_match_all('/([^{}]+)\{([^{}]*)\}/', $css, $blocks, PREG_SET_ORDER);
        foreach ($blocks as [, $selectors, $declarations]) {
            // Commas inside :where(…) or :is(…) don't separate selectors.
            foreach ((array)preg_split('/,(?![^(]*\))/', $selectors) as $selector) {
                $selector = trim((string)preg_replace('/\s+/', ' ', (string)$selector));
                $rules[$selector] = ($rules[$selector] ?? '') . ';' . $declarations;
            }
        }

        return $rules;
    }

    private function maxWidth(string $declarations): ?string
    {
        return preg_match_all('/max-width\s*:\s*([^;]+)/', $declarations, $m) ? trim(end($m[1])) : null;
    }

    public function testSubpagesShareTheTextColumnOnEveryLayout(): void
    {
        $rules = $this->rules();
        foreach (ThemeRegistry::get('bootstrap')->layouts as $layout) {
            $text = null;
            foreach ($rules as $selector => $declarations) {
                // The text column: .content itself, or its text children on the landing layout.
                if (preg_match('/^\.layout-' . preg_quote($layout, '/') . ' \.content( > :not\(.*\))?$/', $selector)) {
                    $text = $this->maxWidth($declarations) ?? $text;
                }
            }
            $subpages = $this->maxWidth($rules[".layout-$layout .subpages"] ?? '');
            $this->assertSame($text, $subpages, "layout $layout: the subpage cards and the text have the same width");
        }
    }

    /**
     * The page's column (title, text, tables, figures, callouts, subpage cards) is as wide as the
     * landing page's cards from the tablet breakpoint up, on the default and landing layouts: it
     * was 44rem (704px), which left most of a desktop window empty (0.3.11). Phones keep 44rem,
     * which is wider than their window anyway, so nothing changes there.
     */
    public function testDefaultAndLandingUseTheWideColumnFromTablets(): void
    {
        $css = (string)file_get_contents(ThemeRegistry::get('bootstrap')->path . 'webroot/css/theme.css');
        $this->assertMatchesRegularExpression('/--imp-column-width\s*:\s*44rem/', $css);
        $this->assertMatchesRegularExpression('/@media \(min-width: 768px\) \{\s*:root \{ --imp-column-width: 1140px; \}/', $css);

        $rules = $this->rules();
        $this->assertSame('var(--imp-column-width)', $this->maxWidth($rules['.layout-default .content'] ?? ''));
        $this->assertSame('var(--imp-column-width)', $this->maxWidth($rules['.layout-default .page-head'] ?? ''));
        $this->assertSame('var(--imp-column-width)', $this->maxWidth($rules['.layout-landing .content > :not(:where(.hero))'] ?? ''));
        // Cards and galleries are in that same column now, not a wider one of their own.
        $this->assertNull($this->maxWidth($rules['.layout-landing .content > .cards'] ?? ''));
        // The wide layout stays unbounded.
        $this->assertNull($this->maxWidth($rules['.layout-wide .content'] ?? ''));
    }

    /**
     * Running text keeps a readable line length inside the wider column; tables, figures and
     * callouts don't.
     */
    public function testRunningTextKeepsAReadableMeasure(): void
    {
        $rules = $this->rules();
        foreach (['default', 'landing'] as $layout) {
            foreach (['p', 'ul', 'ol', 'blockquote'] as $tag) {
                $declarations = '';
                foreach ($rules as $selector => $d) {
                    if (preg_match('/^\.layout-' . $layout . ' \.content > :is\(([^)]*)\)$/', $selector, $m) && in_array($tag, array_map('trim', explode(',', $m[1])), true)) {
                        $declarations .= $d;
                    }
                }
                $this->assertStringContainsString('var(--imp-text-width)', (string)$this->maxWidth($declarations), "$layout $tag");
            }
        }
        $this->assertMatchesRegularExpression('/--imp-text-width\s*:\s*56rem/', (string)file_get_contents(ThemeRegistry::get('bootstrap')->path . 'webroot/css/theme.css'));
    }

    public function testWideTablesScrollInsideTheColumn(): void
    {
        $this->assertMatchesRegularExpression('/overflow-x\s*:\s*auto/', $this->rules()['.content .table-scroll'] ?? '');
    }

    public function testLandingSubpagesAreCenteredLikeTheText(): void
    {
        $rules = $this->rules();
        $declarations = $rules['.layout-landing .subpages'] ?? '';
        $this->assertMatchesRegularExpression('/margin-left\s*:\s*auto/', $declarations);
        $this->assertMatchesRegularExpression('/margin-right\s*:\s*auto/', $declarations);
        $this->assertMatchesRegularExpression('/padding-left\s*:\s*1rem/', $declarations, 'the same side padding as the text, on phones too');
    }

    /**
     * The split hero's row has Bootstrap's negative gutter margin on top. The hero must contain
     * it, or a hero that opens the page (landing layout) slides 24px up over the header (0.3.1).
     */
    public function testHeroContainsItsRowMargins(): void
    {
        $this->assertMatchesRegularExpression('/display\s*:\s*flow-root/', $this->rules()['.hero'] ?? '');
    }

    /**
     * The hero's app icon is small (96px, smaller on phones) with iOS-style corners, whatever
     * size the uploaded file is.
     */
    public function testHeroIconIsSmallAndRounded(): void
    {
        $declarations = $this->rules()['.hero-icon'] ?? '';
        $this->assertMatchesRegularExpression('/(^|;)\s*width\s*:\s*96px/', $declarations);
        $this->assertMatchesRegularExpression('/(^|;)\s*height\s*:\s*96px/', $declarations);
        $this->assertMatchesRegularExpression('/border-radius\s*:\s*22\.5%/', $declarations);
        $this->assertMatchesRegularExpression('/object-fit\s*:\s*cover/', $declarations);
    }

    /**
     * A centered hero (no image) centers its paragraphs, which are narrower than the column, and
     * its payment form, a flex row: they sat at the left of the centered title (the app pages).
     */
    public function testCenteredHeroCentersItsBlocks(): void
    {
        $rules = $this->rules();
        $this->assertMatchesRegularExpression('/max-width\s*:\s*36rem/', $rules['.hero-text p'] ?? '');
        $paragraphs = $rules['.hero-text.text-center p'] ?? '';
        $this->assertMatchesRegularExpression('/margin-left\s*:\s*auto/', $paragraphs);
        $this->assertMatchesRegularExpression('/margin-right\s*:\s*auto/', $paragraphs);
        $this->assertMatchesRegularExpression('/justify-content\s*:\s*center/', $rules['.hero-text.text-center .payment form'] ?? '');
    }

    public function testDisabledButtonLooksAndActsDisabled(): void
    {
        $declarations = $this->rules()['.btn-unavailable'] ?? '';
        $this->assertMatchesRegularExpression('/pointer-events\s*:\s*none/', $declarations);
        $this->assertMatchesRegularExpression('/opacity\s*:\s*\.7/', $declarations);
    }

    /**
     * A card's title is an h3 inside .content: without this it takes the text's heading margin
     * (2.25rem) and the card opens with a gap.
     */
    public function testCardTitlesHaveNoHeadingMargin(): void
    {
        $this->assertMatchesRegularExpression('/margin-top\s*:\s*0\b/', $this->rules()['.content-card .card-title'] ?? '');
    }

    /**
     * A post's text is a centered reading column; its figures and tables are wider, centered too,
     * and a diagram (SVG) fills that width (0.5.2: the column hugged the left edge, leaving an
     * empty strip on the right on wide screens, and diagrams were held to the text's width). So
     * are videos: clips shown side by side in one video were too small in the text's column.
     */
    public function testArticleCentersItsTextAndWidensFiguresAndTables(): void
    {
        $rules = $this->rules();
        foreach (['.layout-article .article-head', '.layout-article .content > :not(.content-figure, .table-scroll, .video, .embed)', '.layout-article .article-pager'] as $selector) {
            $declarations = $rules[$selector] ?? '';
            $this->assertSame('var(--imp-article-width)', $this->maxWidth($declarations), $selector);
            $this->assertMatchesRegularExpression('/margin-left\s*:\s*auto/', $declarations, $selector);
            $this->assertMatchesRegularExpression('/margin-right\s*:\s*auto/', $declarations, $selector);
        }
        $wide = $rules['.layout-article .content > :is(.content-figure, .table-scroll, .video, .embed)'] ?? '';
        $this->assertSame('1140px', $this->maxWidth($wide));
        $this->assertMatchesRegularExpression('/margin-left\s*:\s*auto/', $wide);
        $this->assertMatchesRegularExpression('/width\s*:\s*100%/', $rules['.layout-article .content-figure img[src$=".svg"]'] ?? '');
        // No cap left on the whole article, which held figures to the text's width.
        $this->assertNull($this->maxWidth($rules['.layout-article .article'] ?? ''));
    }
}
