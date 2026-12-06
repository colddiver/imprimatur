<?php
declare(strict_types=1);

namespace App\Test\TestCase\Theme;

use App\Markdown\ComponentRegistry;
use App\Payment\Prices;
use App\Payment\PriceView;
use App\Site\SiteMedia;
use App\Site\SiteNode;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Theme\ThemeRegistry;
use DOMDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every theme must provide every component, layout and page template, and render a page that
 * uses all of them into well-formed HTML. A theme is complete or it doesn't build.
 */
class ThemeContractTest extends TestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function themes(): array
    {
        $out = [];
        foreach (array_keys(ThemeRegistry::all()) as $folder) {
            $out[$folder] = [$folder];
        }

        return $out;
    }

    #[DataProvider('themes')]
    public function testThemeHasEveryTemplate(string $folder): void
    {
        $theme = ThemeRegistry::get($folder);
        $templates = $theme->path . 'templates/';
        foreach (ComponentRegistry::names() as $component) {
            $this->assertFileExists($templates . "element/components/$component.php", "component $component");
        }
        // Error pages too: the public site's errors use the theme (layout/error.php, templates/Error/).
        foreach (['element/image.php', 'Site/page.php', 'Site/not_found.php', 'layout/error.php', 'Error/error400.php', 'Error/error500.php'] as $file) {
            $this->assertFileExists($templates . $file);
        }
        foreach ($theme->layouts as $layout) {
            $this->assertFileExists($templates . "layout/$layout.php", "layout $layout");
            $template = $theme->templateFor($layout);
            $this->assertFileExists($templates . "Site/$template.php", "layout $layout: view template $template");
            $this->assertNotSame('', $theme->layoutDescriptions()[$layout], "layout $layout says what it is for");
        }
    }

    #[DataProvider('themes')]
    public function testRendersEveryComponentAsValidHtml(string $folder): void
    {
        $body = <<<'MD'
:::hero{image="media:shot" variant=dark}
# Big title
Intro text.
::button[Get started]{href="page:2"}
:::

:::hero{image="media:shot" layout=cover}
# Cover title
Over the photo.
:::

Plain **text**, a [link](page:2), a list:

- one
- two

| A | B |
|---|---|
| 1 | 2 |

![A caption](media:shot "Caption text")

:::gallery{columns=3}
![](media:shot)
![](media:shot)
:::

::::cards{columns=2}
:::card[First]{image="media:shot" href="page:2"}
Card text.
:::
:::card[Second]
More.
:::
:::card[App]{image="media:shot" image-style=icon href="page:2"}
An app.
:::
::::

:::callout[Note]{variant=warning}
Careful.
:::

::::tabs
:::tab[One]
First tab.
:::
:::tab[Two]
Second tab.
:::
::::

::::accordion
:::item[Question]
Answer.
:::
::::

::video[Demo]{src="media:clip" poster="media:shot"}

::contact-form[Send it]{privacy="page:2" subject=privacy}

::payment[Support us]{price="tip" for="donation"}

:::hero{icon="media:shot"}
# App
Tagline.
::button[App Store]{disabled}
:::
MD;
        $node = fn(int $id, string $slug, string $layout, string $text): SiteNode => new SiteNode(
            $id,
            'page',
            null,
            $id,
            $id,
            ucfirst($slug),
            $slug,
            $text,
            'Excerpt',
            'Description',
            $layout,
            null,
            null,
            [],
            false,
        );
        $media = [
            'shot' => new SiteMedia(1, 'shot', 1, str_repeat('a', 64), 'png', 'image/png', 1600, 900, 'Screenshot', null, 0.5, 0.5, false),
            'clip' => new SiteMedia(2, 'clip', 2, str_repeat('b', 64), 'mp4', 'video/mp4', null, null, null, null, 0.5, 0.5, false),
        ];
        $theme = ThemeRegistry::get($folder);

        foreach ($theme->layouts as $layout) {
            $state = new SiteState(
                [1 => $node(1, 'home', $layout, $body), 2 => $node(2, 'about', 'default', 'About.')],
                $media,
                ['main' => [['label' => 'About', 'node_id' => 2]], 'footer' => [['label' => 'About', 'node_id' => 2]]],
            );
            $prices = new Prices(['tip' => new PriceView('tip', 'Support', 'cad', 500, null, 1, true, false)], true, false);
            $page = (new SiteRenderer(theme: $theme, prices: $prices))->page($state, $state->node(1));

            $this->assertSame([], $page->diagnostics->all(), "$folder/$layout content diagnostics");
            $this->assertWellFormed($page->html, "$folder/$layout");
            $this->assertStringContainsString('Big title', $page->html);
            $this->assertStringContainsString('Second tab.', $page->html);
            $this->assertStringContainsString('hero-cover', $page->html);
            $this->assertStringContainsString('class="img-fluid card-icon"', $page->html);
            $this->assertStringContainsString('href="/about/"', $page->html);
            $this->assertStringContainsString('action="/_contact"', $page->html);
            $this->assertStringContainsString('<altcha-widget', $page->html);
            $this->assertStringContainsString('aria-disabled="true"', $page->html);
            $this->assertStringContainsString('action="/_pay"', $page->html);
            $this->assertStringContainsString('name="price" value="tip"', $page->html);
        }
    }

    private function assertWellFormed(string $html, string $label): void
    {
        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($html, LIBXML_NONET);
        $errors = array_filter(
            libxml_get_errors(),
            // libxml's HTML parser doesn't know HTML5 elements; only structural errors count.
            fn($e) => !str_contains($e->message, 'Tag ') || !str_contains($e->message, 'invalid'),
        );
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $this->assertSame([], array_map(fn($e) => trim($e->message) . ' line ' . $e->line, array_values($errors)), $label);
    }
}
