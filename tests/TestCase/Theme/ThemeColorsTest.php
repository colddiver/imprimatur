<?php
declare(strict_types=1);

namespace App\Test\TestCase\Theme;

use App\Theme\Theme;
use App\Theme\ThemeColors;
use App\Theme\ThemeRegistry;
use PHPUnit\Framework\TestCase;

class ThemeColorsTest extends TestCase
{
    private function theme(): Theme
    {
        return new Theme('test', 'Test', '1.0.0', ['default'], ['main'], '/tmp/', colors: [
            'accent' => [
                'label' => 'Accent', 'description' => '', 'default' => '#0f64a9', 'contrast' => '#ffffff',
                'light' => ['--accent' => '', '--accent-rgb' => 'rgb', '--hover' => 'darker 20'],
                'dark' => ['--accent' => 'readable #061526'],
            ],
            'brand' => [
                'label' => 'Brand', 'description' => '', 'default' => '#02182f', 'contrast' => '#ffffff',
                'light' => ['--brand' => '', '--current' => 'mix accent 50'],
                'dark' => [],
            ],
        ]);
    }

    public function testAnUntouchedThemeGetsNoVariables(): void
    {
        $this->assertSame(['light' => [], 'dark' => []], (new ThemeColors($this->theme(), []))->variables());
        // The theme's own defaults chosen again, or junk, change nothing either.
        $same = new ThemeColors($this->theme(), ['accent' => '#0F64A9', 'brand' => 'red', 'other' => '#123456']);
        $this->assertSame(['light' => [], 'dark' => []], $same->variables());
        $this->assertSame(['accent' => '#0f64a9', 'brand' => '#02182f'], $same->values());
    }

    public function testStepsDeriveEachVariable(): void
    {
        $colors = new ThemeColors($this->theme(), ['accent' => '#b3261e']);
        $this->assertSame([
            'light' => ['--accent' => '#b3261e', '--accent-rgb' => '179, 38, 30', '--hover' => '#8f1e18'],
            'dark' => ['--accent' => '#c75f5a'],
        ], $colors->variables());
        $this->assertGreaterThanOrEqual(4.5, ThemeColors::contrast('#c75f5a', '#061526'), 'readable on the dark background');

        // A colour mixing in another uses that one's current value.
        $brand = new ThemeColors($this->theme(), ['brand' => '#000000', 'accent' => '#ffffff']);
        $this->assertSame('#808080', $brand->variables()['light']['--current']);
    }

    public function testColoursThatDontReadWellAreRefused(): void
    {
        $colors = new ThemeColors($this->theme(), []);
        $this->assertNull($colors->problem('accent', '#b3261e'));
        $this->assertSame(
            'Accent: #ffcc00 against #ffffff reads at only 1.5:1; it needs at least 4.5:1 to stay readable. Choose a darker or stronger colour.',
            $colors->problem('accent', '#FFCC00'),
        );
        $this->assertSame('Accent: "blue" isn\'t a colour like #0f64a9.', $colors->problem('accent', 'blue'));
        $this->assertSame('The theme has no colour "nope".', $colors->problem('nope', '#000000'));
        $this->assertEqualsWithDelta(21.0, ThemeColors::contrast('#000000', '#ffffff'), 0.01);
    }

    public function testTheBootstrapThemesDefaultsReadWell(): void
    {
        $theme = ThemeRegistry::get('bootstrap');
        $this->assertSame(['accent', 'brand', 'ink'], array_keys($theme->colors));
        $colors = new ThemeColors($theme, []);
        foreach ($theme->colors as $key => $color) {
            $this->assertNull($colors->problem($key, $color['default']), $key);
        }
    }
}
