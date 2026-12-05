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
}
