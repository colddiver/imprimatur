<?php
declare(strict_types=1);

namespace App\Markdown;

use App\Site\SiteMedia;
use App\Theme\Theme;

/**
 * URLs for media files. Published versions are served by nginx from /m/<sha256>/; draft
 * versions (only in a preview) by the admin door.
 *
 * Published raster images also have resized variants at the widths the theme asks for, in
 * WebP and in a fallback format (see MediaService::publishFiles()).
 */
final class MediaUrls
{
    /**
     * @param list<int> $widths Variant widths the rendering theme uses.
     * @param string|null $language The page's language, for alt texts and captions; null for the main one.
     */
    public function __construct(
        private readonly string $draftBase = '/admin/media',
        private readonly array $widths = Theme::DEFAULT_IMAGE_WIDTHS,
        public readonly ?string $language = null,
    ) {
    }

    /**
     * Data a theme template gets for an image or file.
     *
     * @return array<string, mixed>
     */
    public function data(SiteMedia $media): array
    {
        $original = $this->original($media);
        $texts = $media->texts($this->language);
        $webp = [];
        $fallback = [];
        if (!$media->draft && self::hasVariants($media)) {
            $extension = self::fallbackExtension($media);
            foreach (self::variantWidths((int)$media->width, $this->widths) as $width) {
                $webp[] = sprintf('/m/%s/%s-%d.webp %dw', $media->sha256, $media->name, $width, $width);
                $fallback[] = sprintf('/m/%s/%s-%d.%s %dw', $media->sha256, $media->name, $width, $extension, $width);
            }
            // The original closes the fallback list, for screens wider than every variant.
            $fallback[] = sprintf('%s %dw', $original, $media->width);
        }

        return [
            'name' => $media->name,
            'url' => $original,
            // WebP variants, for <source type="image/webp">.
            'srcset' => count($fallback) > 1 ? implode(', ', $webp) : '',
            // The same widths in the fallback format, for the <img> itself.
            'fallbackSrcset' => count($fallback) > 1 ? implode(', ', $fallback) : '',
            'width' => $media->width,
            'height' => $media->height,
            'alt' => (string)$texts['alt'],
            'caption' => $texts['caption'],
            'focalX' => $media->focalX,
            'focalY' => $media->focalY,
            'mime' => $media->mimeType,
            'extension' => $media->extension,
            'bytes' => $media->bytes,
            'isImage' => $media->isImage(),
            'draft' => $media->draft,
        ];
    }

    public function original(SiteMedia $media): string
    {
        return $media->draft
            ? sprintf('%s/%d', $this->draftBase, $media->versionId)
            : sprintf('/m/%s/%s.%s', $media->sha256, $media->name, $media->extension);
    }

    /**
     * Variant widths for an image of the given width: every theme width below it.
     *
     * @param list<int> $widths
     * @return list<int>
     */
    public static function variantWidths(int $width, array $widths = Theme::DEFAULT_IMAGE_WIDTHS): array
    {
        return array_values(array_filter($widths, fn(int $w): bool => $w < $width));
    }

    /**
     * Raster images get resized variants. GIF keeps its animation; SVG is already any size.
     */
    public static function hasVariants(SiteMedia $media): bool
    {
        return $media->isImage()
            && $media->width !== null
            && !in_array($media->mimeType, ['image/gif', 'image/svg+xml'], true);
    }

    /**
     * The variants' fallback format: PNG for PNG originals (transparency, sharp edges), else JPEG.
     */
    public static function fallbackExtension(SiteMedia $media): string
    {
        return $media->mimeType === 'image/png' ? 'png' : 'jpg';
    }
}
