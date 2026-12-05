<?php
declare(strict_types=1);

namespace App\Service;

use finfo;
use GdImage;

/**
 * The site's icon (favicon, home-screen icons). Imprimatur ships a default in
 * resources/site-icon/; an Admin can replace it in Settings with any square-ish image, which is
 * cropped to a square and turned into every size browsers ask for.
 *
 * The files are served by SiteIconController on both doors, at fixed URLs. Pages link to them
 * with ?v=<version>, so a new icon shows up as soon as the page cache is rebuilt.
 */
class SiteIconService
{
    /**
     * Published file name => square size in pixels (0: the multi-size favicon.ico).
     */
    public const FILES = [
        'favicon.ico' => 0,
        'icon-192.png' => 192,
        'icon-512.png' => 512,
        'apple-touch-icon.png' => 180,
    ];

    /**
     * Sizes inside favicon.ico.
     */
    private const ICO_SIZES = [16, 32, 48];

    private const ACCEPTED = ['image/png', 'image/jpeg', 'image/webp', 'image/gif'];

    private const MIN_SIZE = 64;

    public function __construct(
        private readonly string $customDir = DATA . 'site-icon',
        private readonly string $defaultDir = ROOT . DS . 'resources' . DS . 'site-icon',
    ) {
    }

    /**
     * Replaces the icon with an uploaded image.
     *
     * @throws \App\Service\SiteIconException When the file isn't a usable image.
     */
    public function install(string $file): void
    {
        $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($file);
        if (!in_array($mime, self::ACCEPTED, true)) {
            throw new SiteIconException('The icon must be a PNG, JPEG, WebP or GIF image.');
        }
        // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- GD warns on bad input; checked below.
        $image = @imagecreatefromstring((string)file_get_contents($file));
        if (!$image instanceof GdImage) {
            throw new SiteIconException('This image can\'t be read.');
        }
        if (min(imagesx($image), imagesy($image)) < self::MIN_SIZE) {
            throw new SiteIconException(sprintf('The icon must be at least %1$d × %1$d pixels.', self::MIN_SIZE));
        }

        $files = self::render(self::square($image));
        if (!is_dir($this->customDir)) {
            mkdir($this->customDir, 0770, true);
        }
        foreach ($files as $name => $bytes) {
            $tmp = $this->customDir . '/.' . $name . '.tmp';
            file_put_contents($tmp, $bytes);
            rename($tmp, $this->customDir . '/' . $name);
        }
    }

    /**
     * Goes back to Imprimatur's default icon.
     */
    public function reset(): void
    {
        foreach (array_keys(self::FILES) as $name) {
            if (is_file($this->customDir . '/' . $name)) {
                unlink($this->customDir . '/' . $name);
            }
        }
    }

    public function isCustom(): bool
    {
        return is_file($this->customDir . '/icon-512.png');
    }

    /**
     * Path of a published icon file, or null for an unknown name.
     */
    public function path(string $name): ?string
    {
        if (!isset(self::FILES[$name])) {
            return null;
        }
        $custom = $this->customDir . '/' . $name;

        return $this->isCustom() && is_file($custom) ? $custom : $this->defaultDir . DS . $name;
    }

    /**
     * Changes whenever the icon does: a cache-busting query string for the links.
     */
    public function version(): string
    {
        $path = (string)$this->path('icon-512.png');

        return is_file($path) ? substr((string)hash_file('sha256', $path), 0, 10) : '0';
    }

    /**
     * The links for a page's <head>: data only, so a theme writes the markup.
     *
     * @return list<array{rel: string, href: string, sizes: string|null, type: string|null}>
     */
    public function links(): array
    {
        $v = '?v=' . $this->version();

        return [
            ['rel' => 'icon', 'href' => '/favicon.ico' . $v, 'sizes' => '32x32', 'type' => null],
            ['rel' => 'icon', 'href' => '/icon-192.png' . $v, 'sizes' => '192x192', 'type' => 'image/png'],
            ['rel' => 'apple-touch-icon', 'href' => '/apple-touch-icon.png' . $v, 'sizes' => null, 'type' => null],
        ];
    }

    /**
     * Every published file from one square image.
     *
     * @return array<string, string> file name => bytes
     */
    public static function render(GdImage $square): array
    {
        $out = [];
        foreach (self::FILES as $name => $size) {
            $out[$name] = $size === 0
                ? self::ico(array_map(fn(int $s): string => self::png(self::resize($square, $s)), self::ICO_SIZES), self::ICO_SIZES)
                : self::png(self::resize($square, $size));
        }

        return $out;
    }

    /**
     * The centre square of an image, as a true-colour image with alpha.
     */
    private static function square(GdImage $image): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $side = min($w, $h);
        $out = self::canvas($side);
        imagealphablending($out, false);
        imagecopy($out, $image, 0, 0, intdiv($w - $side, 2), intdiv($h - $side, 2), $side, $side);
        imagealphablending($out, true);

        return $out;
    }

    private static function resize(GdImage $square, int $size): GdImage
    {
        $out = self::canvas($size);
        imagecopyresampled($out, $square, 0, 0, 0, 0, $size, $size, imagesx($square), imagesy($square));

        return $out;
    }

    private static function canvas(int $size): GdImage
    {
        $image = imagecreatetruecolor(max(1, $size), max(1, $size));
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, (int)imagecolorallocatealpha($image, 0, 0, 0, 127));
        imagealphablending($image, true);

        return $image;
    }

    private static function png(GdImage $image): string
    {
        imagesavealpha($image, true);
        ob_start();
        imagepng($image, null, 9);

        return (string)ob_get_clean();
    }

    /**
     * An ICO file holding PNG images (supported by every current browser).
     *
     * @param list<string> $pngs
     * @param list<int> $sizes
     */
    private static function ico(array $pngs, array $sizes): string
    {
        $count = count($pngs);
        $header = pack('vvv', 0, 1, $count);
        $directory = '';
        $data = '';
        $offset = 6 + 16 * $count;
        foreach ($pngs as $i => $png) {
            $size = $sizes[$i] >= 256 ? 0 : $sizes[$i];
            $directory .= pack('CCCCvvVV', $size, $size, 0, 0, 1, 32, strlen($png), $offset);
            $data .= $png;
            $offset += strlen($png);
        }

        return $header . $directory . $data;
    }
}
