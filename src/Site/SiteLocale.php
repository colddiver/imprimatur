<?php
declare(strict_types=1);

namespace App\Site;

use Cake\Core\Configure;
use Cake\I18n\I18n;
use Closure;
use Locale;

/**
 * What visitors read that isn't content (the theme's fixed texts, form messages, dates, amounts)
 * goes through CakePHP's I18n, in the page's language. The locale is set only while a page is
 * rendered: the admin, notifications and logs keep the app's own.
 */
final class SiteLocale
{
    /**
     * The ICU locale of a site language: `pt-BR` is pt_BR. The app's default locale (en_US) also
     * says how its own language writes dates and amounts.
     */
    public static function of(string $language): string
    {
        $default = (string)Configure::read('App.defaultLocale', 'en_US');

        return Locale::getPrimaryLanguage($default) === $language ? $default : str_replace('-', '_', $language);
    }

    /**
     * Runs $render in a language, then goes back to the locale before.
     *
     * @template T
     * @param \Closure(): T $render
     * @return T
     */
    public static function in(string $language, Closure $render): mixed
    {
        $before = I18n::getLocale();
        I18n::setLocale(self::of($language));
        try {
            return $render();
        } finally {
            I18n::setLocale($before);
        }
    }
}
