<?php
declare(strict_types=1);

namespace App\Test\TestCase\Theme;

use App\Theme\Theme;
use PHPUnit\Framework\TestCase;

/**
 * theme.json's layouts: a list of names, or names with what each is for and the view template
 * (templates/Site/) that arranges it.
 */
class ThemeLoadTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = TMP . 'theme-load-' . bin2hex(random_bytes(4)) . DS . 'sample';
        mkdir($this->dir, 0770, true);
    }

    protected function tearDown(): void
    {
        unlink($this->dir . DS . 'theme.json');
        rmdir($this->dir);
        rmdir(dirname($this->dir));
    }

    /**
     * @param array<string, mixed> $json
     */
    private function load(array $json): Theme
    {
        file_put_contents($this->dir . DS . 'theme.json', json_encode(['title' => 'Sample', 'version' => '1.0.0'] + $json));

        return Theme::load($this->dir);
    }

    public function testListOfNames(): void
    {
        $theme = $this->load(['layouts' => ['default', 'wide']]);
        $this->assertSame(['default', 'wide'], $theme->layouts);
        $this->assertSame('page', $theme->templateFor('wide'));
        $this->assertSame(['default' => '', 'wide' => ''], $theme->layoutDescriptions());
    }

    public function testLayoutsWithDescriptionsAndTemplates(): void
    {
        $theme = $this->load(['layouts' => [
            'default' => ['description' => 'Most pages.'],
            'landing' => ['description' => 'Opens with a hero.', 'template' => 'landing'],
        ]]);
        $this->assertSame(['default', 'landing'], $theme->layouts);
        $this->assertSame('page', $theme->templateFor('default'));
        $this->assertSame('landing', $theme->templateFor('landing'));
        // A layout the theme doesn't offer falls back to default, template included.
        $this->assertSame('page', $theme->templateFor('gallery'));
        $this->assertSame(['default' => 'Most pages.', 'landing' => 'Opens with a hero.'], $theme->layoutDescriptions());
    }
}
