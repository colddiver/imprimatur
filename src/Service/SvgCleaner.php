<?php
declare(strict_types=1);

namespace App\Service;

use enshrined\svgSanitize\Sanitizer;

/**
 * Makes an uploaded SVG safe to serve: only known elements and attributes stay (no scripts,
 * event handlers, foreignObject or javascript: links), outside references are removed, and the
 * size comes from its width and height or its viewBox. nginx also serves SVG files with a
 * sandboxing Content-Security-Policy, in case anything gets through.
 */
final class SvgCleaner
{
    /**
     * @return array{0: string, 1: int|null, 2: int|null} bytes, width, height
     */
    public static function clean(string $svg): array
    {
        $sanitizer = new Sanitizer();
        $sanitizer->removeRemoteReferences(true);
        $sanitizer->removeXMLTag(false);
        $clean = $sanitizer->sanitize($svg);
        if ($clean === false || trim($clean) === '' || !str_contains($clean, '<svg')) {
            throw new ChangesetException('This SVG drawing could not be read.');
        }
        [$width, $height] = self::size($clean);

        return [$clean, $width, $height];
    }

    /**
     * @return array{0: int|null, 1: int|null}
     */
    private static function size(string $svg): array
    {
        if (!preg_match('/<svg\b[^>]*>/is', $svg, $tag)) {
            return [null, null];
        }
        $attr = function (string $name) use ($tag): ?string {
            return preg_match('/\s' . $name . '\s*=\s*["\']([^"\']*)["\']/i', $tag[0], $m) ? trim($m[1]) : null;
        };
        $px = fn(?string $v): ?int => $v !== null && preg_match('/^(\d+(?:\.\d+)?)(px)?$/', $v, $m) ? (int)round((float)$m[1]) : null;
        $width = $px($attr('width'));
        $height = $px($attr('height'));
        $box = $attr('viewBox');
        if (($width === null || $height === null) && $box !== null) {
            $parts = preg_split('/[\s,]+/', $box) ?: [];
            if (count($parts) === 4 && (float)$parts[2] > 0 && (float)$parts[3] > 0) {
                $width ??= (int)round((float)$parts[2]);
                $height ??= (int)round((float)$parts[3]);
            }
        }

        return [$width ?: null, $height ?: null];
    }
}
