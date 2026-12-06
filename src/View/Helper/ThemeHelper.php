<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * Theme settings in a page: the colours an Admin chose (App\Theme\ThemeColors) as CSS variables,
 * after the theme's stylesheet so they win.
 *
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class ThemeHelper extends Helper
{
    /**
     * A <style> element setting the variables, or '' when none were changed.
     *
     * @param array{light: array<string, string>, dark: array<string, string>}|null $variables
     */
    public function colorStyle(?array $variables): string
    {
        if ($variables === null || ($variables['light'] === [] && $variables['dark'] === [])) {
            return '';
        }
        $block = function (string $selector, array $declarations): string {
            $lines = [];
            foreach ($declarations as $name => $value) {
                // Names come from theme.json (checked when it loads), values from ThemeColors:
                // colours and "r, g, b" only. Checked again, as nothing else may reach the page.
                $color = preg_match('/^(#[0-9a-f]{6}|\d{1,3}, \d{1,3}, \d{1,3})$/', (string)$value);
                if ($color && preg_match('/^--[a-z0-9-]+$/', (string)$name)) {
                    $lines[] = '    ' . $name . ': ' . $value . ';';
                }
            }

            return $lines === [] ? '' : $selector . " {\n" . implode("\n", $lines) . "\n}\n";
        };

        // Light mode isn't plain :root, which the dark mode's <html> matches too: a light-only
        // colour would then override the theme's dark value.
        return "<style>\n" . $block(':root:not([data-bs-theme="dark"])', $variables['light'])
            . $block('[data-bs-theme="dark"]', $variables['dark']) . "</style>\n";
    }
}
