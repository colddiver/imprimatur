<?php
declare(strict_types=1);

namespace App\Test\TestCase\Markdown;

use App\Markdown\ComponentRendererInterface;
use App\Markdown\DirectiveSyntax;
use App\Markdown\MarkdownRenderer;
use App\Markdown\RenderContext;
use App\Site\SiteMedia;
use App\Site\SiteNode;
use App\Site\SiteState;
use PHPUnit\Framework\TestCase;

class MarkdownRendererTest extends TestCase
{
    private function state(): SiteState
    {
        $node = fn(int $id, string $slug, ?int $parent = null): SiteNode => new SiteNode(
            $id,
            'page',
            $parent,
            0,
            $id,
            "Page $id",
            $slug,
            '',
            null,
            null,
            'default',
            null,
            null,
            [],
            false,
        );

        return new SiteState(
            [1 => $node(1, 'home'), 2 => $node(2, 'apps'), 3 => $node(3, 'example-app', 2)],
            ['shot' => new SiteMedia(1, 'shot', 9, str_repeat('a', 64), 'png', 'image/png', 1000, 500, 'Shot', null, 0.5, 0.5, false)],
            [],
        );
    }

    /**
     * @return array{0: string, 1: list<array{level: string, message: string}>}
     */
    private function render(string $markdown, string $linkBase = ''): array
    {
        $components = new class implements ComponentRendererInterface {
            public function component(string $name, array $data): string
            {
                $children = implode('|', array_map(fn($c) => $c['name'] . ':' . $c['label'], $data['children']));

                return sprintf('<x-%s label="%s" attrs="%s" children="%s">%s</x-%s>', $name, $data['label'], htmlspecialchars((string)json_encode($data['attributes'])), $children, $data['html'], $name);
            }

            public function image(array $image): string
            {
                return sprintf('<x-img src="%s" alt="%s" inline="%s">', $image['url'], $image['alt'], $image['inline'] ? '1' : '0');
            }
        };
        $context = new RenderContext($this->state(), $components, linkBase: $linkBase);
        $html = (new MarkdownRenderer())->render($markdown, $context);

        return [$html, $context->diagnostics->all()];
    }

    public function testRawHtmlIsEscaped(): void
    {
        [$html] = $this->render("<script>alert(1)</script>\n\n<img src=x onerror=alert(1)>");
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringNotContainsString('<img', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testUnsafeLinksAreDropped(): void
    {
        [$html, $diagnostics] = $this->render('[a](javascript:alert(1)) [b](data:text/html,x)');
        $this->assertStringNotContainsString('javascript:', $html);
        $this->assertStringNotContainsString('data:', $html);
        $this->assertNotEmpty($diagnostics);
    }

    public function testPageLinksResolveToPathsAndFollowTheLinkBase(): void
    {
        [$html, $diagnostics] = $this->render('[Example App](page:3#pricing) [home](page:1)');
        $this->assertStringContainsString('href="/apps/example-app/#pricing"', $html);
        $this->assertStringContainsString('href="/"', $html);
        $this->assertSame([], $diagnostics);

        [$preview] = $this->render('[Example App](page:3)', '/admin/preview/7');
        $this->assertStringContainsString('href="/admin/preview/7/apps/example-app/"', $preview);
    }

    public function testMissingPageIsAnError(): void
    {
        [, $diagnostics] = $this->render('[x](page:42)');
        $this->assertSame('error', $diagnostics[0]['level']);
    }

    public function testImageOnlyParagraphBecomesBlockImage(): void
    {
        [$html, $diagnostics] = $this->render("![](media:shot)\n\nText with ![inline](media:shot) image.");
        $this->assertStringContainsString('<x-img src="/m/' . str_repeat('a', 64) . '/shot.png" alt="Shot" inline="0">', $html);
        $this->assertStringNotContainsString('<p><x-img src="/m/' . str_repeat('a', 64) . '/shot.png" alt="Shot"', $html);
        $this->assertStringContainsString('alt="inline" inline="1"', $html, 'Markdown alt text wins');
        $this->assertSame([], $diagnostics);
    }

    public function testExternalImagesAreRefused(): void
    {
        [$html, $diagnostics] = $this->render('![x](https://example.com/a.png)');
        $this->assertStringNotContainsString('example.com', $html);
        $this->assertSame('error', $diagnostics[0]['level']);
    }

    public function testNestedComponentsWithMoreColonsOutside(): void
    {
        $md = "::::cards{columns=2}\n:::card[One]{href=\"page:3\"}\nFirst\n:::\n:::card[Two]\nSecond\n:::\n::::";
        [$html, $diagnostics] = $this->render($md);
        $this->assertSame([], $diagnostics);
        $this->assertStringContainsString('<x-cards', $html);
        $this->assertStringContainsString('children="card:One|card:Two"', $html);
        $this->assertStringContainsString('&quot;href&quot;:&quot;\/apps\/example-app\/&quot;', $html);
    }

    public function testComponentRules(): void
    {
        [, $d1] = $this->render('::button[Go]{href="page:3" variant=huge}');
        $this->assertStringContainsString('variant="huge" is not one of', $d1[0]['message']);

        [, $d2] = $this->render('::button{href="page:3"}');
        $this->assertStringContainsString('needs a label', $d2[0]['message']);

        [, $d3] = $this->render(":::card\nx\n:::");
        $this->assertStringContainsString('must be inside "cards"', $d3[0]['message']);

        [, $d4] = $this->render(":::tabs\nloose text\n:::");
        $this->assertStringContainsString('may only contain "tab"', $d4[0]['message']);

        [, $d5] = $this->render(":::callout{color=red}\nx\n:::");
        $this->assertStringContainsString('has no attribute "color"', $d5[0]['message']);

        [, $d6] = $this->render('::callout');
        $this->assertStringContainsString('three (:::name', $d6[0]['message']);
    }

    public function testDisabledButtonNeedsNoHref(): void
    {
        [$html, $d] = $this->render('::button[App Store]{disabled}');
        $this->assertSame([], $d);
        $this->assertStringContainsString(htmlspecialchars('{"disabled":true}'), $html);

        [$html, $d] = $this->render('::button[App Store]{disabled=true href="page:3"}');
        $this->assertSame([], $d);
        $this->assertStringContainsString(htmlspecialchars('"disabled":true'), $html);

        // Without the flag (or with it off), href is required as before.
        [, $d] = $this->render('::button[Go]');
        $this->assertSame(['Component "button" needs the attribute "href".'], array_column($d, 'message'));
        [$html, $d] = $this->render('::button[Go]{disabled=false}');
        $this->assertSame(['Component "button" needs the attribute "href".'], array_column($d, 'message'));
        $this->assertStringContainsString(htmlspecialchars('{"disabled":false}'), $html);

        [, $d] = $this->render('::button[Go]{href="page:3" disabled=soon}');
        $this->assertSame(['Component "button": disabled="soon" is not one of true, false.'], array_column($d, 'message'));
    }

    public function testHeroIcon(): void
    {
        [$html, $d] = $this->render(":::hero{icon=\"media:shot\" image=\"media:shot\" layout=split}\n# App\n:::");
        $this->assertSame([], $d);
        $this->assertStringContainsString(htmlspecialchars('"icon":{'), $html);
        $this->assertStringContainsString(htmlspecialchars('"alt":"Shot"'), $html);

        [, $d] = $this->render(":::hero{icon=\"media:nope\"}\n# App\n:::");
        $this->assertNotEmpty($d);
        $this->assertSame('error', $d[0]['level']);
        $this->assertStringContainsString('nope', $d[0]['message']);
    }

    public function testPresentationAttributesAreRefused(): void
    {
        foreach (['{.red}', '{#main}', '{style="color:red"}', '{class="x"}', '{onclick="x"}'] as $attrs) {
            [, $diagnostics] = $this->render(":::callout$attrs\nx\n:::");
            $this->assertNotEmpty($diagnostics, $attrs);
            $this->assertSame('error', $diagnostics[0]['level'], $attrs);
        }
    }

    public function testAttributeSyntax(): void
    {
        [$attributes, $errors] = DirectiveSyntax::parseAttributes('a="one two" b=\'x\' c=bare flag');
        $this->assertSame(['a' => 'one two', 'b' => 'x', 'c' => 'bare', 'flag' => 'true'], $attributes);
        $this->assertSame([], $errors);

        $this->assertNull(DirectiveSyntax::parseOpening(':::'));
        $this->assertNull(DirectiveSyntax::parseOpening(':not-a-directive'));
        $this->assertSame('hero', DirectiveSyntax::parseOpening(':::hero{variant=dark}')['name'] ?? null);
        $this->assertTrue(DirectiveSyntax::isClosing('::::', 3));
        $this->assertFalse(DirectiveSyntax::isClosing('::', 3));
    }
}
