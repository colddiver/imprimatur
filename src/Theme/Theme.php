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
     */
    public function __construct(
        public readonly string $folder,
        public readonly string $title,
        public readonly string $version,
        public readonly array $layouts,
        public readonly array $menus,
        public readonly string $path,
        public readonly array $imageWidths = self::DEFAULT_IMAGE_WIDTHS,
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
        $layouts = array_values(array_map('strval', (array)$json['layouts']));
        if (!in_array('default', $layouts, true)) {
            throw new RuntimeException(sprintf('Theme "%s" must offer the "default" layout.', $folder));
        }

        $widths = array_values(array_filter(
            array_map('intval', (array)($json['image_widths'] ?? self::DEFAULT_IMAGE_WIDTHS)),
            fn(int $w): bool => $w >= 16 && $w <= 4000,
        ));
        sort($widths);

        return new self(
            $folder,
            (string)$json['title'],
            (string)$json['version'],
            $layouts,
            array_values(array_map('strval', (array)($json['menus'] ?? ['main']))),
            rtrim($path, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR,
            $widths ?: self::DEFAULT_IMAGE_WIDTHS,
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
}
