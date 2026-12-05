<?php
declare(strict_types=1);

namespace App\Service;

/**
 * Menus as editable text, one entry per line, two spaces of indent per level:
 *
 *     Apps | page:3
 *       Example App | page:5
 *     GitHub | https://github.com/example
 */
final class MenuText
{
    /**
     * @param list<array<string, mixed>> $entries
     */
    public static function format(array $entries, int $depth = 0): string
    {
        $out = '';
        foreach ($entries as $entry) {
            $target = isset($entry['node_id']) ? 'page:' . $entry['node_id'] : (string)($entry['url'] ?? '');
            $out .= str_repeat('  ', $depth) . trim((string)($entry['label'] ?? '')) . ' | ' . $target . "\n";
            $out .= self::format(array_values((array)($entry['children'] ?? [])), $depth + 1);
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     * @throws \App\Service\ChangesetException On a line that can't be read.
     */
    public static function parse(string $text): array
    {
        $root = [];
        $paths = [];
        foreach (preg_split('/\R/', $text) ?: [] as $number => $line) {
            if (trim($line) === '') {
                continue;
            }
            $indent = strlen($line) - strlen(ltrim($line, ' '));
            $depth = intdiv($indent, 2);
            if (!str_contains($line, '|')) {
                throw new ChangesetException(sprintf('Menu line %d needs "Label | page:ID" or "Label | https://…".', $number + 1));
            }
            [$label, $target] = array_map('trim', explode('|', trim($line), 2));
            $entry = ['label' => $label];
            if (preg_match('/^page:(\d+)$/', $target, $m)) {
                $entry['node_id'] = (int)$m[1];
            } elseif (preg_match('#^https?://\S+$#i', $target)) {
                $entry['url'] = $target;
            } else {
                throw new ChangesetException(sprintf('Menu line %d: "%s" is not page:ID or an http(s) URL.', $number + 1, $target));
            }
            if ($depth > count($paths)) {
                throw new ChangesetException(sprintf('Menu line %d is indented too far.', $number + 1));
            }
            $paths = array_slice($paths, 0, $depth);
            // Walk to the parent list and append.
            $list = &$root;
            foreach ($paths as $index) {
                $list = &$list[$index]['children'];
            }
            $list[] = $entry;
            $paths[] = count($list) - 1;
            unset($list);
        }

        return $root;
    }
}
