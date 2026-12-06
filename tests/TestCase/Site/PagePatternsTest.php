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

    public function testRealDriftIsStillNamed(): void
    {
        $problems = $this->check(
            ":::hero{icon=\"media:icon\"}\nTagline only.\n\n::button[Download on the App Store]{disabled}\n:::\n\n"
                . "## Requirements\n\n- iOS 18\n\n## Features\n\nPlain text, no cards.\n\n## Features\n\nAgain.\n",
            'default',
        );
        $expected = [
            'App or product page: use the "landing" layout.',
            'App or product page: the hero needs the name as its "# " heading.',
            'App or product page: "## Features" comes before "## Requirements"; keep the order What it is, Features, Screenshots, Requirements, Privacy.',
            'App or product page: "## Features" should hold one card per feature.',
            'App or product page: "## Features" appears twice.',
            'App or product page: "## Privacy" is missing (a link to the privacy policy page); an App Store app needs it.',
        ];
        $this->assertSame($expected, $problems);
    }

    private const HERO_APP = ":::hero{icon=\"media:icon\"}\n# App\n\n::button[Download on the App Store]{disabled}\n:::\n\n";
    private const FEATURES = "## Features\n\n::::cards\n:::card[A]\nx\n:::\n::::\n\n";
    private const APP_END = "## Requirements\n\n- iOS 18\n\n## Privacy\n\nSee [the policy](page:9).\n";

    public function testAShortIntroMayComeBeforeTheSections(): void
    {
        $callout = ":::callout{type=\"warning\"}\nA research project.\n:::\n\n";
        $this->assertSame([], $this->check(self::HERO_APP . $callout . self::FEATURES . self::APP_END));
        $this->assertSame([], $this->check(self::HERO_APP . "One.\n\nTwo.\n\nThree.\n\n" . self::FEATURES . self::APP_END));

        $tooLong = 'App or product page: between the hero and the first section goes only a short intro (up to 3 paragraphs '
            . 'or callouts); put the rest in a section.';
        $this->assertSame([$tooLong], $this->check(self::HERO_APP . "One.\n\nTwo.\n\nThree.\n\nFour.\n\n" . self::FEATURES . self::APP_END));
        $this->assertSame([$tooLong], $this->check(self::HERO_APP . "- a list\n\n" . self::FEATURES . self::APP_END), 'only paragraphs and callouts');
        $this->assertSame([$tooLong], $this->check(self::HERO_APP . "::button[Buy]{href=\"page:2\"}\n\n" . self::FEATURES . self::APP_END));
    }

    public function testOtherSectionsMayFollowTheFeatures(): void
    {
        // Between standard sections, and after them; "What it is" is known and may open.
        $page = self::HERO_APP . "## What it is\n\nLonger.\n\n" . self::FEATURES . "## Quick start\n\n1. Go\n\n"
            . "## Requirements\n\n- iOS 18\n\n## Privacy\n\nSee [the policy](page:9).\n\n## Open source\n\nOn GitHub.\n\n## References\n\nPapers.\n";
        $this->assertSame([], $this->check($page));

        $this->assertSame(
            ['App or product page: "## Pricing" comes before "## Features"; other sections go after it (the order is What it is, Features, Screenshots, Requirements, Privacy).'],
            $this->check(self::HERO_APP . "## Pricing\n\nFree.\n\n" . self::FEATURES . self::APP_END),
        );
        // The standard ones still keep their order, others in between or not.
        $this->assertSame(
            ['App or product page: "## Requirements" comes before "## Privacy"; keep the order What it is, Features, Screenshots, Requirements, Privacy.'],
            $this->check(self::HERO_APP . self::FEATURES . "## Privacy\n\nSee [the policy](page:9).\n\n## Hosting\n\nDocker.\n\n## Requirements\n\n- iOS 18\n"),
        );
        $this->assertSame(
            ['App or product page: "## What it is" comes before "## Features"; keep the order What it is, Features, Screenshots, Requirements, Privacy.'],
            $this->check(self::HERO_APP . self::FEATURES . "## What it is\n\nLate.\n\n" . self::APP_END),
        );
    }

    public function testRequirementsAndPrivacyAreForAppStoreApps(): void
    {
        // Self-hosted software: its button leads to the source or the service.
        $software = ":::hero{icon=\"media:icon\"}\n# Tool\n\n::button[Source on GitHub]{href=\"https://github.com/example/tool\"}\n:::\n\n";
        $this->assertSame([], $this->check($software . self::FEATURES . "## Hosting\n\nDocker.\n"));
        $this->assertSame([], $this->check(":::hero{icon=\"media:icon\"}\n# Tool\n:::\n\n" . self::FEATURES), 'no button: not an app');
        // Given anyway, they are still checked.
        $this->assertSame(
            ['App or product page: "## Privacy" should hold a link to the privacy policy page.'],
            $this->check($software . self::FEATURES . "## Privacy\n\nNone collected.\n"),
        );
        // Features stays required for both.
        $this->assertSame(['App or product page: "## Features" is missing (one card per feature).'], $this->check($software . "## Hosting\n\nDocker.\n"));

        // An App Store app, by its button's label or its address.
        $missing = [
            'App or product page: "## Requirements" is missing (a short list); an App Store app needs it.',
            'App or product page: "## Privacy" is missing (a link to the privacy policy page); an App Store app needs it.',
        ];
        $this->assertSame($missing, $this->check(self::HERO_APP . self::FEATURES));
        $byAddress = ":::hero{icon=\"media:icon\"}\n# App\n\n::button[Get it]{href=\"https://apps.apple.com/app/id123\"}\n:::\n\n";
        $this->assertSame($missing, $this->check($byAddress . self::FEATURES));
    }

    public function testScreenshotsMayBeLeftOutButPrivacyNeedsAPageLink(): void
    {
        $problems = $this->check(
            self::HERO_APP . self::FEATURES . "## Requirements\n\n- iOS 18\n\n## Privacy\n\nSee [the policy](https://example.com/privacy).\n",
        );
        $this->assertSame(['App or product page: "## Privacy" should hold a link to the privacy policy page.'], $problems);
    }

    public function testTheApiGetsThePatternsWithoutHowTheyAreRecognised(): void
    {
        $api = PagePatterns::forApi();
        $this->assertSame(
            ['title', 'description', 'layout', 'intro', 'sections', 'other_sections', 'app_store_app_when', 'markdown'],
            array_keys($api['product']),
        );
        $this->assertSame(['heading' => 'Screenshots', 'required' => false, 'holds' => 'a gallery of screenshots'], $api['product']['sections'][2]);
        $this->assertSame('for an App Store app', $api['product']['sections'][3]['required']);
        $this->assertTrue($api['product']['sections'][1]['required']);
        $this->assertSame('any, after Features', $api['product']['other_sections']);
    }
}
