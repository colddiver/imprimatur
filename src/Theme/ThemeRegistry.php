<?php
declare(strict_types=1);

namespace App\Theme;

use App\Service\SettingsService;
use Cake\Core\BasePlugin;
use Cake\Core\Configure;
use Cake\Core\Plugin;
use RuntimeException;
use Throwable;

/**
 * The themes in themes/ and which one is active.
 */
class ThemeRegistry
{
    public const DEFAULT = 'bootstrap';

    /**
     * @var array<string, \App\Theme\Theme>|null
     */
    private static ?array $themes = null;

    /**
     * @return array<string, \App\Theme\Theme> By folder name.
     */
    public static function all(): array
    {
        if (self::$themes === null) {
            self::$themes = [];
            foreach (glob(ROOT . DS . 'themes' . DS . '*', GLOB_ONLYDIR) ?: [] as $dir) {
                $theme = Theme::load($dir);
                self::$themes[$theme->folder] = $theme;
            }
        }

        return self::$themes;
    }

    public static function get(string $folder): Theme
    {
        return self::load(self::all()[$folder] ?? throw new RuntimeException(sprintf('No theme "%s".', $folder)));
    }

    /**
     * Registers a theme as a template-only CakePHP plugin (once), so a view can use it with
     * ViewBuilder::setTheme(). Done on demand so it works the same in web requests, commands
     * and tests.
     */
    public static function load(Theme $theme): Theme
    {
        if (!Plugin::isLoaded($theme->pluginName())) {
            Plugin::getCollection()->add(new BasePlugin([
                'name' => $theme->pluginName(),
                'path' => $theme->path,
                'bootstrap' => false,
                'routes' => false,
                'middleware' => false,
                'console' => false,
                'services' => false,
                'events' => false,
            ]));
        }

        return $theme;
    }

    /**
     * Every image width any theme asks for: variants are made for all of them at publish, so
     * switching or previewing a theme never meets a missing image.
     *
     * @return list<int>
     */
    public static function allImageWidths(): array
    {
        $widths = [];
        foreach (self::all() as $theme) {
            $widths = array_merge($widths, $theme->imageWidths);
        }
        $widths = array_values(array_unique($widths));
        sort($widths);

        return $widths;
    }

    /**
     * The active theme: the `theme` setting (Admin, in Settings), else THEME, else the default.
     */
    public static function active(): Theme
    {
        $folder = self::configured();

        return isset(self::all()[$folder]) ? self::get($folder) : self::get(self::DEFAULT);
    }

    /**
     * The theme chosen in Settings, or THEME from the environment.
     */
    public static function configured(): string
    {
        try {
            $setting = (string)(new SettingsService())->get('theme');
        } catch (Throwable) {
            $setting = ''; // No database yet (first start, before migrations).
        }

        return $setting !== '' ? $setting : (string)Configure::read('Imprimatur.theme', self::DEFAULT);
    }
}
