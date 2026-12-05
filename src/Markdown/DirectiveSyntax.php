<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * Parses a directive's opening line: `:::name[label]{a="b" c=d}`.
 */
final class DirectiveSyntax
{
    private const OPENING = '/^(?<fence>:{2,})(?<name>[a-z][a-z0-9-]*)(?:\[(?<label>[^\]\n]*)\])?(?:\{(?<attrs>[^}\n]*)\})?\s*$/';

    /**
     * @return array{fence: int, name: string, label: string|null, attributes: array<string, string>, errors: list<string>}|null
     */
    public static function parseOpening(string $line): ?array
    {
        if (!preg_match(self::OPENING, trim($line), $m)) {
            return null;
        }
        [$attributes, $errors] = self::parseAttributes($m['attrs'] ?? '');

        return [
            'fence' => strlen($m['fence']),
            'name' => $m['name'],
            'label' => isset($m['label']) && $m['label'] !== '' ? trim($m['label']) : null,
            'attributes' => $attributes,
            'errors' => $errors,
        ];
    }

    /**
     * True for a line made only of colons, at least $min of them.
     */
    public static function isClosing(string $line, int $min): bool
    {
        $line = trim($line);

        return $line !== '' && strspn($line, ':') === strlen($line) && strlen($line) >= $min;
    }

    /**
     * `a="b" c='d' e=f`. Class (`.x`), id (`#x`) and style attributes are reported as errors:
     * content never carries presentation.
     *
     * @return array{0: array<string, string>, 1: list<string>}
     */
    public static function parseAttributes(string $source): array
    {
        $attributes = [];
        $errors = [];
        $source = trim($source);
        $pattern = '/\G\s*(?:'
            . '(?<key>[a-z][a-z0-9-]*)\s*=\s*(?:"(?<dq>[^"]*)"|\'(?<sq>[^\']*)\'|(?<bare>[^\s"\'=]+))'
            . '|(?<shortcut>[.#][^\s]+)'
            . '|(?<flag>[a-z][a-z0-9-]*)'
            . ')/A';
        $offset = 0;
        $length = strlen($source);
        while ($offset < $length) {
            if (!preg_match($pattern, $source, $m, 0, $offset)) {
                $errors[] = sprintf('Cannot read the attributes near "%s".', substr($source, $offset, 20));
                break;
            }
            $offset += strlen($m[0]);
            if (($m['shortcut'] ?? '') !== '') {
                $errors[] = sprintf('"%s": classes and ids are not allowed in content.', $m['shortcut']);
                continue;
            }
            if (($m['flag'] ?? '') !== '') {
                $attributes[$m['flag']] = 'true';
                continue;
            }
            $key = $m['key'] ?? '';
            if ($key === 'style' || $key === 'class' || $key === 'id' || str_starts_with($key, 'on')) {
                $errors[] = sprintf('"%s": presentation and script attributes are not allowed in content.', $key);
                continue;
            }
            $value = ($m['dq'] ?? '') !== '' ? $m['dq'] : (($m['sq'] ?? '') !== '' ? $m['sq'] : ($m['bare'] ?? ''));
            $attributes[$key] = $value;
        }

        return [$attributes, $errors];
    }
}
