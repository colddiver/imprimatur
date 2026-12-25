<?php
declare(strict_types=1);

namespace App\Service;

use App\Markdown\MediaUrls;
use App\Site\Languages;
use App\Site\SiteState;
use App\Theme\ThemeRegistry;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use finfo;
use GdImage;

/**
 * The media library's files.
 *
 * Uploads are stored by content (DATA/media/store/<ab>/<sha256>.<ext>) and are private: a
 * version becomes public only when a changeset that uses it is published, at which point its
 * files are written to DATA/media/public/<sha256>/ (served by nginx at /m/).
 *
 * On upload: the real file type is checked (not the extension), images are re-encoded, which
 * drops EXIF metadata such as GPS positions, SVG drawings go through an allowlist sanitizer
 * (no scripts, event handlers or outside references), and only known types are accepted.
 *
 * Published images get resized variants for every width a theme asks for, in WebP and in a
 * fallback format (PNG for PNG originals, JPEG otherwise): <name>-<width>.webp / .jpg / .png.
 */
class MediaService
{
    public const MAX_BYTES = 25 * 1024 * 1024;

    /**
     * Accepted types => stored extension.
     */
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
        'image/avif' => 'avif',
        'image/svg+xml' => 'svg',
        'application/pdf' => 'pdf',
        'video/mp4' => 'mp4',
    ];

    public function __construct(
        private readonly string $root = DATA . 'media',
        private readonly ?ChangesetService $changesets = null,
    ) {
    }

    /**
     * Adds a file to the library as a new version of an asset (created if the name is new),
     * inside a changeset.
     *
     * @param array{alt?: string|null, caption?: string|null, focal_x?: float|null, focal_y?: float|null, translations?: mixed} $meta
     *   translations: the alt text and caption in the site's other languages, by code.
     * @return array{asset_id: int, version_id: int, name: string, sha256: string}
     */
    public function upload(int $changesetId, string $name, string $file, ?string $originalName, array $meta, Author $author): array
    {
        $changesets = $this->changesets ?? new ChangesetService();
        $changesets->editable($changesetId);

        if (!preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $name) || strlen($name) > 120) {
            throw new ChangesetException('A media name is lower-case letters, digits and single dashes, like "app-home-screen".');
        }
        if (!is_file($file) || filesize($file) === 0) {
            throw new ChangesetException('The upload is empty.');
        }
        if (filesize($file) > self::MAX_BYTES) {
            throw new ChangesetException(sprintf('Files are limited to %d MB.', self::MAX_BYTES / 1048576));
        }

        $mime = self::detectType($file);
        if (!isset(self::TYPES[$mime])) {
            throw new ChangesetException(sprintf(
                'Files of type %s are not accepted. Use JPEG, PNG, WebP, AVIF, GIF, SVG, PDF or MP4.',
                $mime,
            ));
        }
        $extension = self::TYPES[$mime];

        [$bytes, $width, $height] = $this->clean($file, $mime);
        $sha = hash('sha256', $bytes);
        $this->store($sha, $extension, $bytes);

        $file = [
            'sha256' => $sha,
            'extension' => $extension,
            'mime_type' => $mime,
            'size' => strlen($bytes),
            'width' => $width,
            'height' => $height,
            'original_name' => $originalName === null ? null : mb_substr(basename($originalName), 0, 255),
        ];
        $connection = $this->table('MediaAssets')->getConnection();

        return $connection->transactional(function () use ($changesetId, $changesets, $name, $file, $meta, $author) {
            $assets = $this->table('MediaAssets');
            $asset = $assets->find()->where(['name' => $name])->first();
            if ($asset === null) {
                $asset = $assets->newEntity(['name' => $name], ['accessibleFields' => ['*' => true]]);
                if (!$assets->save($asset)) {
                    throw new ChangesetException('Invalid media name.', $asset->getErrors());
                }
            } elseif ($asset->get('deleted') !== null) {
                // A deleted name, used again: the asset starts over, unpublished.
                $asset->set('deleted', null);
                $asset->set('published_version_id', null);
                $assets->saveOrFail($asset);
            }
            $versionId = $this->createVersion((int)$asset->get('id'), $file, $meta, $author);
            $changesets->addMediaVersion($changesetId, (int)$asset->get('id'), $versionId, $asset->get('published_version_id'));

            return ['asset_id' => (int)$asset->get('id'), 'version_id' => $versionId, 'name' => $name, 'sha256' => $file['sha256']];
        });
    }

    /**
     * Changes an asset's alt text, caption or focal point: a new version with the same file.
     *
     * @param array{alt?: string|null, caption?: string|null, focal_x?: float|null, focal_y?: float|null, translations?: mixed} $meta
     *   translations: as for upload(); languages and texts left out keep theirs.
     */
    public function updateMeta(int $changesetId, string $name, array $meta, Author $author): int
    {
        $changesets = $this->changesets ?? new ChangesetService();
        $changesets->editable($changesetId);
        $asset = $this->table('MediaAssets')->find()->where(['name' => $name, 'deleted IS' => null])->first();
        if ($asset === null) {
            throw new ChangesetException(sprintf('Media "%s" doesn\'t exist.', $name));
        }
        // Start from the version this changeset uses, else the published one.
        $item = $this->table('ChangesetItems')->find()
            ->where(['changeset_id' => $changesetId, 'kind' => 'media', 'target_id' => $asset->get('id')])->first();
        $currentId = $item !== null ? $item->get('payload')['version_id'] : $asset->get('published_version_id');
        if ($currentId === null) {
            throw new ChangesetException(sprintf(
                'Media "%s" isn\'t on the live site yet: it only exists in another changeset. Change it there, or upload the file here.',
                $name,
            ));
        }
        $current = $this->table('MediaVersions')->get((int)$currentId);
        $file = [];
        foreach (['sha256', 'extension', 'mime_type', 'size', 'width', 'height', 'original_name'] as $field) {
            $file[$field] = $current->get($field);
        }
        $meta += [
            'alt' => $current->get('alt'),
            'caption' => $current->get('caption'),
            'focal_x' => $current->get('focal_x'),
            'focal_y' => $current->get('focal_y'),
        ];
        $translations = (array)$current->get('translations');
        $versionId = $this->createVersion((int)$asset->get('id'), $file, $meta, $author, $translations);
        $changesets->addMediaVersion($changesetId, (int)$asset->get('id'), $versionId, $asset->get('published_version_id'));

        return $versionId;
    }

    /**
     * The real type of a file, from its content. SVG files without an XML declaration are
     * often reported as plain text or XML; their root element decides.
     */
    public static function detectType(string $file): string
    {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($file);
        if (in_array($mime, ['text/plain', 'text/xml', 'application/xml', 'text/html'], true)) {
            $head = (string)file_get_contents($file, false, null, 0, 4096);
            if (preg_match('/^\s*(<\?xml[^>]*>\s*)?(<!--.*?-->\s*)*(<!DOCTYPE svg[^>]*>\s*)?<svg[\s>]/is', $head)) {
                return 'image/svg+xml';
            }
        }

        return $mime;
    }

    /**
     * Deletes an old version's file to free space (Admin). The version stays in the history,
     * marked purged. Refused for the published version and for versions an open changeset
     * uses. The file itself is kept while another version still shares it.
     */
    public function purgeVersion(int $versionId, Author $author): void
    {
        $versions = $this->table('MediaVersions');
        $version = $versions->find()->where(['id' => $versionId])->first()
            ?? throw new ChangesetException('No such version.');
        if ($version->get('purged') !== null) {
            return;
        }
        $asset = $this->table('MediaAssets')->get((int)$version->get('media_asset_id'));
        if ((int)$asset->get('published_version_id') === $versionId) {
            throw new ChangesetException('This is the version on the live site; it can\'t be deleted.');
        }
        if (in_array($versionId, $this->versionsInOpenChangesets(), true)) {
            throw new ChangesetException('An open changeset uses this version. Publish or abandon it first.');
        }

        $this->forgetFile($version);
    }

    /**
     * Deletes a media asset that nothing uses (Admin): not on any live page, and not needed by a
     * changeset still being worked on. It leaves the library and the site's media list, its
     * files are deleted (stored and public), and its versions stay in the history, marked
     * purged. The live site doesn't change, so this isn't a changeset. Uploading the same name
     * later starts a new asset.
     */
    public function deleteAsset(string $name, MediaUsage $usage = new MediaUsage()): void
    {
        $assets = $this->table('MediaAssets');
        $asset = $assets->find()->where(['name' => $name, 'deleted IS' => null])->first()
            ?? throw new ChangesetException(sprintf('Media "%s" doesn\'t exist.', $name));
        $live = $usage->live();
        if (isset($live[$name])) {
            throw new ChangesetException(sprintf('media:%s is on a live page; take it off the page first.', $name));
        }
        $needs = $usage->openChangesetNeeds();
        if (isset($needs[$name])) {
            throw new ChangesetException(sprintf(
                'media:%s is used in changeset %s. Publish or abandon it first.',
                $name,
                implode(', ', $needs[$name]),
            ));
        }

        $public = null;
        if ($asset->get('published_version_id') !== null) {
            $public = $this->table('MediaVersions')->find()->where(['id' => (int)$asset->get('published_version_id')])->first();
        }
        $assets->getConnection()->transactional(function () use ($assets, $asset): void {
            $asset->set('deleted', DateTime::now());
            $assets->saveOrFail($asset);
            $versions = $this->table('MediaVersions')->find()
                ->where(['media_asset_id' => $asset->get('id'), 'purged IS' => null])->all();
            foreach ($versions as $version) {
                $this->forgetFile($version);
            }
        });
        if ($public !== null) {
            $this->removePublicFiles($name, $public);
        }
    }

    /**
     * Marks a version purged and deletes its stored file, unless another version still uses it.
     */
    private function forgetFile(EntityInterface $version): void
    {
        $versions = $this->table('MediaVersions');
        $version->set('purged', DateTime::now());
        $versions->saveOrFail($version);

        $shared = $versions->find()->where([
            'sha256' => $version->get('sha256'),
            'extension' => $version->get('extension'),
            'purged IS' => null,
        ])->count();
        $path = $this->storedPath((string)$version->get('sha256'), (string)$version->get('extension'));
        if ($shared === 0 && is_file($path)) {
            unlink($path);
        }
    }

    /**
     * Deletes the files publishFiles() wrote for an asset: its original and resized copies, under
     * its own name (another asset with the same content shares the folder, under its name).
     */
    private function removePublicFiles(string $name, EntityInterface $version): void
    {
        $dir = sprintf('%s/public/%s', $this->root, $version->get('sha256'));
        if (!is_dir($dir)) {
            return;
        }
        $files = [sprintf('%s.%s', $name, $version->get('extension'))];
        foreach (ThemeRegistry::allImageWidths() as $width) {
            foreach (['webp', 'jpg', 'png'] as $extension) {
                $files[] = sprintf('%s-%d.%s', $name, $width, $extension);
            }
        }
        foreach ($files as $file) {
            if (is_file($dir . '/' . $file)) {
                unlink($dir . '/' . $file);
            }
        }
        if ((glob($dir . '/*') ?: []) === []) {
            rmdir($dir);
        }
    }

    /**
     * Versions that changesets still being worked on point to (new or as their starting point).
     *
     * @return list<int>
     */
    public function versionsInOpenChangesets(): array
    {
        $open = $this->table('Changesets')->find()->select(['id'])->where(['state IN' => ['open', 'in_review']]);
        $ids = [];
        foreach ($this->table('ChangesetItems')->find()->where(['kind' => 'media', 'changeset_id IN' => $open])->all() as $item) {
            $payload = (array)$item->get('payload');
            foreach (['version_id', 'base_version_id'] as $key) {
                if (isset($payload[$key])) {
                    $ids[] = (int)$payload[$key];
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Path of a stored file (any version, published or not).
     */
    public function storedPath(string $sha256, string $extension): string
    {
        return sprintf('%s/store/%s/%s.%s', $this->root, substr($sha256, 0, 2), $sha256, $extension);
    }

    /**
     * Writes the public files (original and WebP variants) of every media version the state
     * uses, and removes public files no longer in use.
     */
    public function publishFiles(SiteState $state): void
    {
        $public = $this->root . '/public';
        if (!is_dir($public)) {
            mkdir($public, 0770, true);
        }
        $widths = ThemeRegistry::allImageWidths();
        $keep = [];
        foreach ($state->allMedia() as $media) {
            $dir = $public . '/' . $media->sha256;
            $keep[$media->sha256] = true;
            $source = $this->storedPath($media->sha256, $media->extension);
            if (!is_file($source)) {
                continue;
            }
            if (!is_dir($dir)) {
                mkdir($dir, 0770, true);
            }
            $original = sprintf('%s/%s.%s', $dir, $media->name, $media->extension);
            if (!is_file($original)) {
                copy($source, $original);
            }
            if (!MediaUrls::hasVariants($media)) {
                continue;
            }
            $image = null;
            $fallback = MediaUrls::fallbackExtension($media);
            foreach (MediaUrls::variantWidths((int)$media->width, $widths) as $width) {
                $webp = sprintf('%s/%s-%d.webp', $dir, $media->name, $width);
                $other = sprintf('%s/%s-%d.%s', $dir, $media->name, $width, $fallback);
                if (is_file($webp) && is_file($other)) {
                    continue;
                }
                // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- GD warns on bad input; checked below.
                $image ??= @imagecreatefromstring((string)file_get_contents($source));
                if (!$image instanceof GdImage) {
                    break;
                }
                $resized = imagescale($image, $width, -1, IMG_BICUBIC);
                if ($resized === false) {
                    continue;
                }
                imagesavealpha($resized, true);
                self::writeAtomically($webp, fn(string $tmp): bool => imagewebp($resized, $tmp, 82));
                self::writeAtomically($other, fn(string $tmp): bool => $fallback === 'png'
                    ? imagepng($resized, $tmp, 9)
                    : imagejpeg(self::flatten($resized), $tmp, 85));
            }
        }

        foreach (glob($public . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (!isset($keep[basename($dir)])) {
                foreach (glob($dir . '/*') ?: [] as $file) {
                    unlink($file);
                }
                rmdir($dir);
            }
        }
    }

    /**
     * Writes a file through a temporary name, so nginx never serves half of it.
     *
     * @param callable(string): bool $write
     */
    private static function writeAtomically(string $path, callable $write): void
    {
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        if ($write($tmp)) {
            rename($tmp, $path);
        } elseif (is_file($tmp)) {
            unlink($tmp);
        }
    }

    /**
     * An image on white, for formats without transparency (JPEG).
     */
    private static function flatten(GdImage $image): GdImage
    {
        $out = imagecreatetruecolor(imagesx($image), imagesy($image));
        imagefill($out, 0, 0, (int)imagecolorallocate($out, 255, 255, 255));
        imagecopy($out, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $out;
    }

    /**
     * Returns the bytes to store: images re-encoded (dropping metadata), other files as they are.
     *
     * @return array{0: string, 1: int|null, 2: int|null} bytes, width, height
     */
    private function clean(string $file, string $mime): array
    {
        $bytes = (string)file_get_contents($file);
        if (!str_starts_with($mime, 'image/')) {
            return [$bytes, null, null];
        }
        if ($mime === 'image/svg+xml') {
            return SvgCleaner::clean($bytes);
        }
        if ($mime === 'image/avif' && !self::avifSupported()) {
            throw new ChangesetException('This server can\'t read AVIF images. Upload a JPEG, PNG or WebP instead.');
        }
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- warns on bad input; checked below.
        $size = @getimagesizefromstring($bytes);
        if ($size === false) {
            throw new ChangesetException('The image could not be read.');
        }
        [$width, $height] = $size;
        if ($width > 8000 || $height > 8000) {
            throw new ChangesetException('Images are limited to 8000 × 8000 pixels.');
        }
        if ($mime === 'image/gif') {
            // Re-encoding would drop animation; GIF carries no EXIF.
            return [$bytes, $width, $height];
        }

        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- GD warns on bad input; checked below.
        $image = @imagecreatefromstring($bytes);
        if (!$image instanceof GdImage) {
            throw new ChangesetException('The image could not be read.');
        }
        if ($mime === 'image/jpeg') {
            $image = $this->applyOrientation($image, $file);
            [$width, $height] = [imagesx($image), imagesy($image)];
        }
        imagesavealpha($image, true);
        ob_start();
        match ($mime) {
            'image/jpeg' => imagejpeg($image, null, 90),
            'image/png' => imagepng($image, null, 9),
            'image/webp' => imagewebp($image, null, 90),
            'image/avif' => imageavif($image, null, 70),
            default => throw new ChangesetException('Unsupported image type.'),
        };

        return [(string)ob_get_clean(), $width, $height];
    }

    /**
     * Phone photos store their rotation in EXIF, which re-encoding drops; apply it to the pixels
     * first so the photo stays upright.
     */
    private function applyOrientation(GdImage $image, string $file): GdImage
    {
        if (!function_exists('exif_read_data')) {
            return $image;
        }
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- warns on files without EXIF.
        $exif = @exif_read_data($file);
        $orientation = is_array($exif) ? (int)($exif['Orientation'] ?? 1) : 1;
        $rotated = match ($orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };

        return $rotated instanceof GdImage ? $rotated : $image;
    }

    public static function avifSupported(): bool
    {
        return function_exists('imageavif') && !empty(gd_info()['AVIF Support']);
    }

    private function store(string $sha, string $extension, string $bytes): void
    {
        $path = $this->storedPath($sha, $extension);
        if (is_file($path)) {
            return;
        }
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
        file_put_contents($tmp, $bytes);
        rename($tmp, $path);
    }

    /**
     * @param array<string, mixed> $file
     * @param array<string, mixed> $meta
     * @param array<string, array<string, string>> $translations The ones to start from.
     */
    private function createVersion(int $assetId, array $file, array $meta, Author $author, array $translations = []): int
    {
        $translations = self::translations($meta['translations'] ?? [], $translations);
        $versions = $this->table('MediaVersions');
        $version = $versions->newEntity($file + [
            'media_asset_id' => $assetId,
            'alt' => isset($meta['alt']) && trim((string)$meta['alt']) !== '' ? trim((string)$meta['alt']) : null,
            'caption' => isset($meta['caption']) && trim((string)$meta['caption']) !== '' ? trim((string)$meta['caption']) : null,
            'translations' => $translations === [] ? null : $translations,
            'focal_x' => isset($meta['focal_x']) ? (float)$meta['focal_x'] : 0.5,
            'focal_y' => isset($meta['focal_y']) ? (float)$meta['focal_y'] : 0.5,
        ] + $author->fields(), ['accessibleFields' => ['*' => true]]);
        if (!$versions->save($version)) {
            throw new ChangesetException('The media details have errors.', $version->getErrors());
        }

        return (int)$version->get('id');
    }

    /**
     * The alt texts and captions in other languages, checked and added to $current; an empty text
     * removes its translation.
     *
     * @param array<string, array<string, string>> $current
     * @return array<string, array<string, string>>
     */
    private static function translations(mixed $given, array $current): array
    {
        if (!is_array($given)) {
            throw new ChangesetException('Translations are given by language: {"fr": {"alt": "…", "caption": "…"}}.');
        }
        $languages = (new SettingsService())->languages();
        foreach ($given as $code => $texts) {
            $language = Languages::normalize((string)$code);
            if ($language === null || !in_array($language, $languages->others(), true)) {
                throw new ChangesetException(sprintf(
                    '"%s" isn\'t one of the site\'s other languages (Settings). The main language\'s texts are alt and caption.',
                    $code,
                ));
            }
            foreach (['alt' => 500, 'caption' => 1000] as $field => $limit) {
                if (!is_array($texts) || !array_key_exists($field, $texts)) {
                    continue;
                }
                $text = is_scalar($texts[$field]) ? trim((string)$texts[$field]) : '';
                if (mb_strlen($text) > $limit) {
                    throw new ChangesetException(sprintf('The %s in %s is limited to %d characters.', $field, $language, $limit));
                }
                $current[$language][$field] = $text;
            }
            $current[$language] = array_filter($current[$language] ?? [], fn(string $text): bool => $text !== '');
        }

        return array_filter($current);
    }

    private function table(string $alias): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get($alias);
    }
}
