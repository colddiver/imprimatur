<?php
declare(strict_types=1);

namespace App\Site;

/**
 * The version of a media asset that one state of the site uses.
 */
final class SiteMedia
{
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
    ) {
    }

    public function isImage(): bool
    {
        return str_starts_with($this->mimeType, 'image/');
    }
}
