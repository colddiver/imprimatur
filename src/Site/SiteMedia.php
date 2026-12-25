<?php
declare(strict_types=1);

namespace App\Site;

/**
 * The version of a media asset that one state of the site uses.
 */
final class SiteMedia
{
    /**
     * @param array<string, array{alt?: string, caption?: string}> $translations The alt text and
     *   caption in the site's other languages.
     */
    public function __construct(
        public readonly int $assetId,
        public readonly string $name,
        public readonly int $versionId,
        public readonly string $sha256,
        public readonly string $extension,
        public readonly string $mimeType,
        public readonly ?int $width,
        public readonly ?int $height,
        public readonly ?string $alt,
        public readonly ?string $caption,
        public readonly float $focalX,
        public readonly float $focalY,
        public readonly bool $draft,
        public readonly ?int $bytes = null,
        public readonly array $translations = [],
    ) {
    }

    /**
     * Its alt text and caption in a language (null: the main one), each the main language's when
     * it isn't translated.
     *
     * @return array{alt: string|null, caption: string|null}
     */
    public function texts(?string $language): array
    {
        $own = $language === null ? [] : $this->translations[$language] ?? [];

        return ['alt' => $own['alt'] ?? $this->alt, 'caption' => $own['caption'] ?? $this->caption];
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mimeType, 'image/');
    }
}
