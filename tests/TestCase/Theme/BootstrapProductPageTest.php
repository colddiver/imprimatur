<?php
declare(strict_types=1);

namespace App\Test\TestCase\Theme;

use App\Site\SiteMedia;
use App\Site\SiteNode;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Theme\ThemeRegistry;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * The product page's parts in the Bootstrap theme: the hero's app icon and the disabled
 * ("Coming soon") button, rendered through the real templates.
 */
class BootstrapProductPageTest extends TestCase
{
    private function render(string $body, string $layout = 'landing'): DOMXPath
    {
        $node = fn(int $id, string $slug, string $text): SiteNode => new SiteNode(
            $id,
            'page',
            null,
            $id,
            $id,
            ucfirst($slug),
            $slug,
            $text,
            null,
            null,
            $layout,
            null,
            null,
            [],
            false,
        );
        $state = new SiteState(
            [1 => $node(1, 'bikemeter', $body), 2 => $node(2, 'privacy', 'Privacy.')],
            [
                'icon' => new SiteMedia(1, 'icon', 1, str_repeat('a', 64), 'png', 'image/png', 1024, 1024, 'BikeMeter app icon', null, 0.5, 0.5, false),
                'shot' => new SiteMedia(2, 'shot', 2, str_repeat('b', 64), 'png', 'image/png', 1600, 900, 'Screenshot', null, 0.5, 0.5, false),
            ],
            [],
        );
        $page = (new SiteRenderer(theme: ThemeRegistry::get('bootstrap')))->page($state, $state->node(1));
        $this->assertSame([], $page->diagnostics->all());

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page->html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function one(DOMXPath $xpath, string $query): DOMElement
    {
        $nodes = $xpath->query($query);
        $this->assertNotFalse($nodes);
        $this->assertSame(1, $nodes->length, $query);
        $node = $nodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $node);

        return $node;
    }

    public function testHeroIconSitsInTheHeroTextAboveTheTitle(): void
    {
        foreach (['', ' image="media:shot"', ' image="media:shot" layout=cover', ' variant=dark'] as $more) {
            foreach (['landing', 'default', 'wide'] as $layout) {
                $xpath = $this->render(":::hero{icon=\"media:icon\"$more}\n# BikeMeter\nYour ride, measured.\n:::", $layout);
                $icon = $this->one($xpath, '//section[contains(@class, "hero")]//*[contains(@class, "hero-text")]//img[contains(@class, "hero-icon")]');
                $this->assertSame('BikeMeter app icon', $icon->getAttribute('alt'), $more);
                $this->assertSame('eager', $icon->getAttribute('loading'));
                $this->assertSame('96px', $icon->getAttribute('sizes'));
                // The icon comes first, then the title.
                $text = $this->one($xpath, '//*[contains(@class, "hero-text")]');
                $first = $xpath->query('./*[1]', $text)?->item(0);
                $this->assertInstanceOf(DOMElement::class, $first);
                $this->assertContains($first->nodeName, ['img', 'picture'], $more);
                $this->assertSame(1, $xpath->query('.//h1', $text)?->length);
            }
        }
    }

    public function testHeroesWithoutIconAreUnchanged(): void
    {
        $split = $this->render(":::hero{image=\"media:shot\"}\n# Title\n:::");
        $this->assertSame(0, $split->query('//*[contains(@class, "hero-icon")]')?->length);
        $this->one($split, '//section[@class="hero hero-default"]//div[@class="col-lg-6 hero-text"]');
        $this->one($split, '//img[contains(@class, "hero-image")]');

        $cover = $this->render(":::hero{image=\"media:shot\" layout=cover}\n# Title\n:::");
        $this->one($cover, '//section[@class="hero hero-cover"]//img[contains(@class, "hero-cover-image")]');
        $this->assertSame(0, $cover->query('//*[contains(@class, "hero-icon")]')?->length);

        $plain = $this->render(":::hero{variant=dark}\n# Title\n:::");
        $this->one($plain, '//section[@class="hero hero-dark"]//div[@class="col-lg-8 mx-auto text-center hero-text"]');
    }

    public function testDisabledButtonIsNotALink(): void
    {
        foreach (['{disabled}', '{disabled href="page:2"}', '{disabled=true variant=outline}'] as $attributes) {
            $xpath = $this->render("::button[Download on the App Store]$attributes");
            $button = $this->one($xpath, '//*[contains(@class, "content")]//*[contains(@class, "btn-lg")]');
            $this->assertSame('span', $button->nodeName, $attributes);
            $this->assertSame('true', $button->getAttribute('aria-disabled'));
            $this->assertSame('link', $button->getAttribute('role'));
            $this->assertFalse($button->hasAttribute('href'));
            $this->assertFalse($button->hasAttribute('tabindex'), 'not focusable: nothing to trap or skip');
            $this->assertStringContainsString('btn-unavailable', $button->getAttribute('class'));
            $this->assertSame('Download on the App Store Coming soon', trim(preg_replace('/\s+/', ' ', $button->textContent) ?? ''));
            $this->assertSame(0, $xpath->query('//a[contains(@class, "btn-lg")]')?->length);
        }
    }

    public function testEnabledButtonIsAPlainLink(): void
    {
        foreach (['{href="page:2"}', '{href="page:2" disabled=false}'] as $attributes) {
            $xpath = $this->render("::button[Download on the App Store]$attributes");
            $link = $this->one($xpath, '//a[contains(@class, "btn-lg")]');
            $this->assertSame('/privacy/', $link->getAttribute('href'));
            $this->assertFalse($link->hasAttribute('aria-disabled'));
            $this->assertSame('Download on the App Store', trim($link->textContent));
            $this->assertStringNotContainsString('Coming soon', (string)$link->ownerDocument?->saveHTML());
        }
    }
}
