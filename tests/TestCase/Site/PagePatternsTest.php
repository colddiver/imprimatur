<?php
declare(strict_types=1);

namespace App\Test\TestCase\Site;

use App\Markdown\MarkdownRenderer;
use App\Site\PagePatterns;
use PHPUnit\Framework\TestCase;

/**
 * The product page pattern: recognised by its hero with an app icon, and checked section by section.
 */
class PagePatternsTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function check(string $markdown, string $layout = 'landing'): array
    {
        return PagePatterns::check((new MarkdownRenderer())->parse($markdown), $layout);
    }

    public function testThePatternsOwnMarkdownFollowsIt(): void
    {
        $pattern = PagePatterns::get('product');
        $this->assertNotNull($pattern);
        $document = (new MarkdownRenderer())->parse($pattern['markdown']);
        $this->assertSame('product', PagePatterns::recognise($document));
        $this->assertSame([], PagePatterns::check($document, $pattern['layout']));
    }

    public function testOnlyPagesOpeningWithAnIconHeroAreChecked(): void
    {
        $this->assertSame([], $this->check("## Anything\n\nText."));
        $this->assertSame([], $this->check(":::hero\n# A landing page\n:::\n\n## Whatever\n"));
    }

    public function testDriftsAreNamed(): void
    {
        $problems = $this->check(
            ":::hero{icon=\"media:icon\"}\nTagline only.\n:::\n\nAn intro.\n\n## Requirements\n\n- iOS 18\n\n"
                . "## Features\n\nPlain text, no cards.\n\n## Pricing\n\nFree.\n\n## Features\n\nAgain.\n",
            'default',
        );
        $expected = [
            'App or product page: use the "landing" layout.',
            'App or product page: the hero needs the name as its "# " heading.',
            'App or product page: nothing goes between the hero and "## Features"; put it in the hero or in a section.',
            'App or product page: "## Features" comes before "## Requirements"; keep the order Features, Screenshots, Requirements, Privacy.',
            'App or product page: "## Features" should hold one card per feature.',
            'App or product page: "## Pricing" isn\'t one of its sections (Features, Screenshots, Requirements, Privacy).',
            'App or product page: "## Features" appears twice.',
            'App or product page: "## Privacy" is missing (a link to the privacy policy page).',
        ];
        $this->assertSame($expected, $problems);
    }

    public function testScreenshotsMayBeLeftOutButPrivacyNeedsAPageLink(): void
    {
        $problems = $this->check(
            ":::hero{icon=\"media:icon\"}\n# App\n:::\n\n## Features\n\n::::cards\n:::card[A]\nx\n:::\n::::\n\n"
                . "## Requirements\n\n- iOS 18\n\n## Privacy\n\nSee [the policy](https://example.com/privacy).\n",
        );
        $this->assertSame(['App or product page: "## Privacy" should hold a link to the privacy policy page.'], $problems);
    }

    public function testTheApiGetsThePatternsWithoutHowTheyAreRecognised(): void
    {
        $api = PagePatterns::forApi();
        $this->assertSame(['title', 'description', 'layout', 'sections', 'markdown'], array_keys($api['product']));
        $this->assertSame(['heading' => 'Screenshots', 'required' => false, 'holds' => 'a gallery of screenshots'], $api['product']['sections'][1]);
    }
}
