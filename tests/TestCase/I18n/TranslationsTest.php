<?php
declare(strict_types=1);

namespace App\Test\TestCase\I18n;

use App\Theme\ThemeRegistry;
use Cake\I18n\Parser\PoFileParser;
use Cake\TestSuite\TestCase;
use PhpToken;
use PHPUnit\Framework\Attributes\DataProvider;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Every language the app and its themes come with says everything: a text added or changed in the
 * code without its translation fails here, not as an English line on a French page.
 */
class TranslationsTest extends TestCase
{
    /**
     * @return array<string, array{string, string, string, string}> po file, domain, function, code folder
     */
    public static function files(): array
    {
        $out = [];
        foreach (glob(ROOT . '/resources/locales/*/default.po') ?: [] as $po) {
            $out['app ' . basename(dirname($po))] = [$po, 'default', '__', ROOT . '/src'];
        }
        foreach (ThemeRegistry::all() as $theme) {
            $domain = str_replace('-', '_', $theme->folder) . '_theme';
            foreach (glob($theme->path . "resources/locales/*/$domain.po") ?: [] as $po) {
                $out[$theme->folder . ' ' . basename(dirname($po))] = [$po, $domain, '__d', $theme->path . 'templates'];
            }
        }

        return $out;
    }

    public function testFrenchIsThere(): void
    {
        $this->assertArrayHasKey('app fr', self::files());
        $this->assertArrayHasKey('bootstrap fr', self::files());
    }

    #[DataProvider('files')]
    public function testEveryTextIsTranslated(string $po, string $domain, string $function, string $code): void
    {
        $messages = [];
        foreach ((new PoFileParser())->parse($po) as $id => $message) {
            $text = $message['_context'][''] ?? $message;
            $messages[(string)$id] = is_string($text) ? $text : '';
        }
        unset($messages['']);
        $used = $this->texts($code, $function, $domain);
        $this->assertNotEmpty($used);
        $this->assertSame([], array_values(array_diff($used, array_keys(array_filter($messages)))), 'not translated');
        $this->assertSame([], array_values(array_diff(array_keys($messages), $used)), 'no longer used');
        foreach ($messages as $id => $text) {
            $this->assertSame($this->placeholders((string)$id), $this->placeholders($text), (string)$id);
            $this->assertStringNotContainsString("'", $text, 'typographic quotes: \' has a meaning in ICU messages');
        }
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/\{\d+\}/', $text, $m);
        sort($m[0]);

        return $m[0];
    }

    /**
     * The literal texts given to __() or __d('<domain>', …) in a folder.
     *
     * @return list<string>
     */
    private function texts(string $folder, string $function, string $domain): array
    {
        $texts = [];
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($folder)) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }
            $tokens = array_values(array_filter(
                PhpToken::tokenize((string)file_get_contents($file->getPathname())),
                fn(PhpToken $t): bool => !$t->isIgnorable(),
            ));
            foreach ($tokens as $i => $token) {
                if (!$token->is(T_STRING) || $token->text !== $function || ($tokens[$i + 1]->text ?? '') !== '(') {
                    continue;
                }
                $i += 2;
                if ($function === '__d') {
                    $this->assertSame("'$domain'", $tokens[$i]->text, $file->getPathname() . ': the theme\'s own domain');
                    $i += 2;
                }
                $text = '';
                while ($tokens[$i]->is(T_CONSTANT_ENCAPSED_STRING)) {
                    $text .= $tokens[$i]->text[0] === "'"
                        ? str_replace(["\\'", '\\\\'], ["'", '\\'], substr($tokens[$i]->text, 1, -1))
                        : stripcslashes(substr($tokens[$i]->text, 1, -1));
                    if ($tokens[$i + 1]->text !== '.') {
                        break;
                    }
                    $i += 2;
                }
                $this->assertNotSame('', $text, $file->getPathname() . ':' . $token->line . ' gives a text that isn\'t written there');
                $texts[] = $text;
            }
        }

        return array_values(array_unique($texts));
    }
}
