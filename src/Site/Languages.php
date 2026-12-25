<?php
declare(strict_types=1);

namespace App\Site;

use InvalidArgumentException;
use Locale;

/**
 * The site's languages (Admin → Settings): the main one, whose pages have no prefix in their
 * address, and the others, whose pages live under theirs (`/fr/`, `/pt-br/`). Codes are BCP 47
 * tags: a language, optionally with a script or a region (`fr`, `pt-BR`, `zh-Hant`).
 */
final class Languages
{
    public const DEFAULT = 'en';

    /**
     * @param non-empty-list<string> $codes The main language first.
     */
    public function __construct(private readonly array $codes = [self::DEFAULT])
    {
    }

    /**
     * From a list as people write it ("en, fr, pt-br"), the main language first.
     *
     * @throws \InvalidArgumentException With a message for the person who wrote it.
     */
    public static function parse(string $list): self
    {
        $codes = [];
        foreach (preg_split('/[\s,;]+/', $list, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $code) {
            $codes[] = self::normalize($code) ?? throw new InvalidArgumentException(
                sprintf('"%s" isn\'t a language code such as en, fr or pt-BR.', $code),
            );
        }

        return new self(array_values(array_unique($codes)) ?: [self::DEFAULT]);
    }

    /**
     * The canonical form of a code (`PT-br` → `pt-BR`), or null for something that isn't one.
     */
    public static function normalize(string $code): ?string
    {
        if (!preg_match('/^([a-z]{2,3})(?:-([a-z]{4}))?(?:-([a-z]{2}))?$/i', trim($code), $m)) {
            return null;
        }
        $language = strtolower($m[1]);
        // ICU gives back the code itself for a language it doesn't know.
        if (Locale::getDisplayLanguage($language, 'en') === $language) {
            return null;
        }
        $script = ($m[2] ?? '') === '' ? '' : '-' . ucfirst(strtolower($m[2]));
        $region = ($m[3] ?? '') === '' ? '' : '-' . strtoupper($m[3]);

        return $language . $script . $region;
    }

    public function main(): string
    {
        return $this->codes[0];
    }

    /**
     * @return non-empty-list<string>
     */
    public function all(): array
    {
        return $this->codes;
    }

    /**
     * @return list<string>
     */
    public function others(): array
    {
        return array_slice($this->codes, 1);
    }

    public function has(string $code): bool
    {
        return in_array($code, $this->codes, true);
    }

    /**
     * What a language's addresses start with: '' for the main one, '/fr' for French.
     */
    public function prefix(string $code): string
    {
        return $code === $this->main() ? '' : '/' . self::slug($code);
    }

    /**
     * The language an address is in, by its prefix.
     */
    public function ofPath(string $path): string
    {
        $first = explode('/', trim($path, '/'))[0];
        foreach ($this->others() as $code) {
            if ($first === self::slug($code)) {
                return $code;
            }
        }

        return $this->main();
    }

    /**
     * A code as it appears in addresses and menu names: `pt-br`.
     */
    public static function slug(string $code): string
    {
        return strtolower($code);
    }

    /**
     * A language's name in that language, for visitors: "Français", "Português (Brasil)".
     */
    public static function name(string $code): string
    {
        $name = (string)Locale::getDisplayName($code, $code);

        return mb_strtoupper(mb_substr($name, 0, 1)) . mb_substr($name, 1);
    }

    /**
     * The menu a language uses in place of $menu, when it has one: `main-fr`. The main
     * language's menus have no suffix.
     */
    public function menu(string $menu, string $code): string
    {
        return $code === $this->main() ? $menu : $menu . '-' . self::slug($code);
    }

    public function __toString(): string
    {
        return implode(', ', $this->codes);
    }
}
