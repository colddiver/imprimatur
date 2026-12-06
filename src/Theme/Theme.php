<?php
declare(strict_types=1);

namespace App\Theme;

use Cake\Utility\Inflector;
use RuntimeException;

/**
 * A theme: one folder under themes/ with a theme.json, templates and assets.
 * See docs/architecture.md, "Themes: content and look kept apart".
 */
final class Theme
{
    /**
     * Widths of the resized image variants, when theme.json doesn't list `image_widths`.
     */
    public const DEFAULT_IMAGE_WIDTHS = [480, 960, 1600, 2400];

    /**
     * @param list<string> $layouts
     * @param list<string> $menus
     * @param list<int> $imageWidths Widths of the resized image variants its templates use.
     * @param array<string, array{description: string, template: string}> $layoutDetails By layout:
     *   what it is for (shown to people and agents), and the view template in templates/Site/ that
     *   arranges the page inside the layout of the same name (templates/layout/).
     * @param array<string, array{label: string, description: string, default: string, contrast: string, light: array<string, string>, dark: array<string, string>}> $colors
     *   The colours an Admin may change (Settings), by key: see ThemeColors.
     */
    public function __construct(
        public readonly string $folder,
        public readonly string $title,
        public readonly string $version,
        public readonly array $layouts,
        public readonly array $menus,
        public readonly string $path,
        public readonly array $imageWidths = self::DEFAULT_IMAGE_WIDTHS,
        public readonly array $layoutDetails = [],
        public readonly array $colors = [],
    ) {
    }

    /**
     * Loads themes/<folder>/theme.json.
     */
    public static function load(string $path): self
    {
        $folder = basename(rtrim($path, DIRECTORY_SEPARATOR));
        $file = $path . DIRECTORY_SEPARATOR . 'theme.json';
        $json = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;
        if (!is_array($json) || !isset($json['title'], $json['version'], $json['layouts'])) {
            throw new RuntimeException(sprintf('Theme "%s" has no valid theme.json.', $folder));
        }
        // Either a list of names, or {"name": {"description": "…", "template": "page"}}.
        $details = [];
        foreach ((array)$json['layouts'] as $key => $value) {
            $name = is_array($value) ? (string)$key : (string)$value;
            $details[$name] = [
                'description' => is_array($value) ? (string)($value['description'] ?? '') : '',
                'template' => is_array($value) && isset($value['template']) ? (string)$value['template'] : 'page',
            ];
        }
        $layouts = array_keys($details);
        if (!in_array('default', $layouts, true)) {
            throw new RuntimeException(sprintf('Theme "%s" must offer the "default" layout.', $folder));
        }

        $widths = array_values(array_filter(
            array_map('intval', (array)($json['image_widths'] ?? self::DEFAULT_IMAGE_WIDTHS)),
            fn(int $w): bool => $w >= 16 && $w <= 4000,
        ));
        sort($widths);

        $colors = [];
        foreach ((array)($json['colors'] ?? []) as $key => $color) {
            $valid = is_array($color) && preg_match('/^[a-z][a-z0-9-]*$/', (string)$key);
            if (!$valid || !ThemeColors::isHex((string)($color['default'] ?? ''))) {
                throw new RuntimeException(sprintf('Theme "%s": colour "%s" needs a key and a default like #0f64a9.', $folder, $key));
            }
            $variables = fn(mixed $list): array => array_filter(
                array_map('strval', (array)$list),
                fn(string $v, int|string $name): bool => (bool)preg_match('/^--[a-z0-9-]+$/', (string)$name),
                ARRAY_FILTER_USE_BOTH,
            );
            $colors[(string)$key] = [
                'label' => (string)($color['label'] ?? $key),
                'description' => (string)($color['description'] ?? ''),
                'default' => strtolower((string)$color['default']),
                'contrast' => ThemeColors::isHex((string)($color['contrast'] ?? '')) ? strtolower((string)$color['contrast']) : '#ffffff',
                'light' => $variables($color['light'] ?? []),
                'dark' => $variables($color['dark'] ?? []),
            ];
        }

        return new self(
            $folder,
            (string)$json['title'],
            (string)$json['version'],
            $layouts,
            array_values(array_map('strval', (array)($json['menus'] ?? ['main']))),
            rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
            $widths ?: self::DEFAULT_IMAGE_WIDTHS,
            $details,
            $colors,
        );
    }

    /**
     * The CakePHP plugin name the theme is registered under (themes/bootstrap → BootstrapTheme).
     */
    public function pluginName(): string
    {
        return Inflector::camelize(str_replace('-', '_', $this->folder)) . 'Theme';
    }

    /**
     * Public URL of the theme's webroot (served by nginx through webroot/themes/<folder>).
     */
    public function assetUrl(string $file = ''): string
    {
        return '/themes/' . $this->folder . '/' . ltrim($file, '/');
    }

    /**
     * The layout to use for a page: its own if the theme offers it, otherwise default.
     */
    public function layoutFor(string $layout): string
    {
        return in_array($layout, $this->layouts, true) ? $layout : 'default';
    }

    /**
     * The view template (templates/Site/<template>.php) that arranges a page with this layout.
     */
    public function templateFor(string $layout): string
    {
        return $this->layoutDetails[$this->layoutFor($layout)]['template'] ?? 'page';
    }

    /**
     * @return array<string, string> What each layout is for, by name (empty when the theme doesn't say).
     */
    public function layoutDescriptions(): array
    {
        $descriptions = [];
        foreach ($this->layouts as $layout) {
            $descriptions[$layout] = $this->layoutDetails[$layout]['description'] ?? '';
        }

        return $descriptions;
    }
}
