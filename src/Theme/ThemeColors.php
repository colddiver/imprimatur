<?php
declare(strict_types=1);

namespace App\Theme;

/**
 * The colours an Admin chose for a theme (Settings), turned into the CSS variables the theme
 * declares for them in theme.json:
 *
 *     "colors": {"accent": {"label": "Accent", "default": "#0f64a9", "contrast": "#ffffff",
 *         "light": {"--imp-accent": "", "--imp-accent-rgb": "rgb", "--link-hover": "darker 20"},
 *         "dark": {"--imp-accent": "readable #061526"}}}
 *
 * Each variable's value is the colour after its steps, read left to right: `darker N` and
 * `lighter N` (mixed with N% black or white), `mix KEY N` (N% of another of the theme's colours),
 * `readable HEX` (lightened until it reads at 4.5:1 on that background), then `rgb` to write it as
 * "r, g, b" for Bootstrap's rgba() variables. Only colours that differ from the theme's default
 * are written, so an untouched theme renders exactly as before.
 */
final class ThemeColors
{
    public const MIN_CONTRAST = 4.5;

    /**
     * @param array<string, string> $chosen By key; unknown keys and bad values are ignored.
     */
    public function __construct(
        private readonly Theme $theme,
        private readonly array $chosen,
    ) {
    }

    public static function isHex(string $value): bool
    {
        return (bool)preg_match('/^#[0-9a-fA-F]{6}$/', $value);
    }

    /**
     * The value of each colour: the chosen one, or the theme's default.
     *
     * @return array<string, string>
     */
    public function values(): array
    {
        $values = [];
        foreach ($this->theme->colors as $key => $color) {
            $chosen = $this->chosen[$key] ?? '';
            $values[$key] = self::isHex($chosen) ? strtolower($chosen) : $color['default'];
        }

        return $values;
    }

    /**
     * The CSS variables to set, for light and dark mode; empty when nothing was changed.
     *
     * @return array{light: array<string, string>, dark: array<string, string>}
     */
    public function variables(): array
    {
        $values = $this->values();
        $out = ['light' => [], 'dark' => []];
        foreach ($this->theme->colors as $key => $color) {
            if ($values[$key] === $color['default']) {
                continue;
            }
            foreach (['light', 'dark'] as $mode) {
                foreach ($color[$mode] as $variable => $steps) {
                    $out[$mode][$variable] = $this->apply($values[$key], $steps, $values);
                }
            }
        }

        return $out;
    }

    /**
     * Why a colour can't be used, or null: it must read at 4.5:1 against the colour the theme
     * puts with it (white text on a button, or the page's white behind a link).
     */
    public function problem(string $key, string $value): ?string
    {
        $color = $this->theme->colors[$key] ?? null;
        if ($color === null) {
            return sprintf('The theme has no colour "%s".', $key);
        }
        if (!self::isHex($value)) {
            return sprintf('%s: "%s" isn\'t a colour like #0f64a9.', $color['label'], $value);
        }
        $ratio = self::contrast($value, $color['contrast']);
        if ($ratio < self::MIN_CONTRAST) {
            return sprintf(
                '%s: %s against %s reads at only %.1f:1; it needs at least %.1f:1 to stay readable. Choose a darker or stronger colour.',
                $color['label'],
                strtolower($value),
                $color['contrast'],
                floor($ratio * 10) / 10,
                self::MIN_CONTRAST,
            );
        }

        return null;
    }

    /**
     * WCAG contrast ratio of two colours, 1 to 21.
     */
    public static function contrast(string $a, string $b): float
    {
        $la = self::luminance($a);
        $lb = self::luminance($b);

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    /**
     * @param array<string, string> $values
     */
    private function apply(string $hex, string $steps, array $values): string
    {
        $words = preg_split('/\s+/', trim($steps)) ?: [];
        $rgb = false;
        $count = count($words);
        for ($i = 0; $i < $count; $i++) {
            switch ($words[$i]) {
                case 'darker':
                    $hex = self::mix($hex, '#000000', (int)($words[++$i] ?? 0));
                    break;
                case 'lighter':
                    $hex = self::mix($hex, '#ffffff', (int)($words[++$i] ?? 0));
                    break;
                case 'mix':
                    $other = $values[$words[++$i] ?? ''] ?? $hex;
                    $hex = self::mix($hex, $other, (int)($words[++$i] ?? 0));
                    break;
                case 'readable':
                    $background = $words[++$i] ?? '#ffffff';
                    if (!self::isHex($background)) {
                        break;
                    }
                    $towards = self::luminance($background) < 0.5 ? '#ffffff' : '#000000';
                    $steps = 0;
                    while ($steps++ < 100 && self::contrast($hex, $background) < self::MIN_CONTRAST) {
                        $hex = self::mix($hex, $towards, 5);
                    }
                    break;
                case 'rgb':
                    $rgb = true;
                    break;
            }
        }

        return $rgb ? implode(', ', self::channels($hex)) : $hex;
    }

    /**
     * $hex with $percent of $other mixed in.
     */
    private static function mix(string $hex, string $other, int $percent): string
    {
        $p = max(0, min(100, $percent)) / 100;
        $a = self::channels($hex);
        $b = self::channels($other);

        return sprintf('#%02x%02x%02x', ...array_map(fn(int $x, int $y): int => (int)round($x * (1 - $p) + $y * $p), $a, $b));
    }

    /**
     * @return array{int, int, int}
     */
    private static function channels(string $hex): array
    {
        return [(int)hexdec(substr($hex, 1, 2)), (int)hexdec(substr($hex, 3, 2)), (int)hexdec(substr($hex, 5, 2))];
    }

    private static function luminance(string $hex): float
    {
        $linear = array_map(function (int $c): float {
            $s = $c / 255;

            return $s <= 0.03928 ? $s / 12.92 : (($s + 0.055) / 1.055) ** 2.4;
        }, self::channels($hex));

        return 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];
    }
}
