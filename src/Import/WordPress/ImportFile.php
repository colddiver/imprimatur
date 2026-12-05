<?php
declare(strict_types=1);

namespace App\Import\WordPress;

use RuntimeException;

/**
 * Reads an import file: a WordPress export (WXR) or JSON in the importer's shape.
 */
final class ImportFile
{
    /**
     * @return array{site: string, pages: list<array<string, mixed>>, menus: list<array<string, mixed>>}
     */
    public static function read(string $content): array
    {
        $trimmed = ltrim($content);
        if (str_starts_with($trimmed, '{')) {
            $data = json_decode($content, true);
            if (!is_array($data) || !isset($data['site'], $data['pages']) || !is_array($data['pages'])) {
                throw new RuntimeException('The JSON needs "site" and "pages".');
            }

            return [
                'site' => (string)$data['site'],
                'pages' => array_values($data['pages']),
                'menus' => array_values((array)($data['menus'] ?? [])),
            ];
        }

        return WxrReader::read($content);
    }
}
