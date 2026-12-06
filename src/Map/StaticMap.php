<?php
declare(strict_types=1);

namespace App\Map;

use Cake\Core\Configure;
use Cake\Http\Client;
use Closure;
use GdImage;
use Throwable;

/**
 * The still image of a map, made when a page is rendered from a tile server (OpenStreetMap's by
 * default) and kept in DATA/cache/maps, served at /_map/<file>. A page shows it until the live
 * map has loaded (the theme's script loads /js/site/map.js when the map comes into view), and
 * without JavaScript. A few tiles per map, fetched once: the image is reused for as long as its
 * pins, zoom and tile server stay the same. Each use marks it (its modification time); an image
 * no page has used for a week is deleted by prune(), which runs after every page cache rebuild.
 *
 * MAP_TILE_URL=none turns maps off: the theme then shows links to the places on OpenStreetMap.
 */
class StaticMap
{
    public const WIDTH = 1280;
    public const HEIGHT = 560;
    private const TILE = 256;
    // Room kept around the pins when the zoom is chosen to fit them.
    private const MARGIN_X = 120;
    private const MARGIN_Y = 80;
    public const DEFAULT_ZOOM = 14;
    private const MAX_FIT_ZOOM = 16;
    public const KEEP_UNUSED = 7 * 86400;

    /**
     * @var \Closure(string): ?string
     */
    private Closure $fetch;

    /**
     * @param string|null $tileUrl A tile address with {z}, {x} and {y}; null for MAP_TILE_URL.
     * @param (callable(string): ?string)|null $fetch Gets a tile's bytes (null when it fails).
     */
    public function __construct(
        private ?string $tileUrl = null,
        private readonly string $dir = DATA . 'cache' . DS . 'maps',
        ?callable $fetch = null,
    ) {
        $this->tileUrl ??= (string)Configure::read('Imprimatur.mapTileUrl');
        $this->fetch = $fetch !== null ? Closure::fromCallable($fetch) : $this->download(...);
    }

    public function enabled(): bool
    {
        return str_contains((string)$this->tileUrl, '{z}') && str_contains((string)$this->tileUrl, '{x}')
            && str_contains((string)$this->tileUrl, '{y}');
    }

    public function tileUrl(): string
    {
        return (string)$this->tileUrl;
    }

    /**
     * Where the map looks: the zoom given, or the closest one that fits every pin, and the
     * middle of the pins.
     *
     * @param non-empty-list<array{lat: float, lon: float}> $pins
     * @return array{zoom: int, lat: float, lon: float}
     */
    public static function view(array $pins, ?int $zoom = null): array
    {
        $fit = $zoom ?? (count($pins) === 1 ? self::DEFAULT_ZOOM : 3);
        if ($zoom === null && count($pins) > 1) {
            for ($z = self::MAX_FIT_ZOOM; $z > 3; $z--) {
                $xs = array_map(fn(array $p): float => self::x($p['lon'], $z), $pins);
                $ys = array_map(fn(array $p): float => self::y($p['lat'], $z), $pins);
                $wide = max($xs) - min($xs) <= self::WIDTH - 2 * self::MARGIN_X;
                if ($wide && max($ys) - min($ys) <= self::HEIGHT - 2 * self::MARGIN_Y) {
                    $fit = $z;
                    break;
                }
            }
        }
        $xs = array_map(fn(array $p): float => self::x($p['lon'], $fit), $pins);
        $ys = array_map(fn(array $p): float => self::y($p['lat'], $fit), $pins);
        $world = self::TILE * 2 ** $fit;
        $cx = (min($xs) + max($xs)) / 2;
        $cy = (min($ys) + max($ys)) / 2;

        return [
            'zoom' => $fit,
            'lat' => round(rad2deg(atan(sinh(M_PI * (1 - 2 * $cy / $world)))), 6),
            'lon' => round($cx / $world * 360 - 180, 6),
        ];
    }

    /**
     * The image's public URL, made on first use; null when maps are off or a tile couldn't be had.
     *
     * @param non-empty-list<array{lat: float, lon: float}> $pins
     * @param array{zoom: int, lat: float, lon: float} $view From view().
     */
    public function image(array $pins, array $view): ?string
    {
        if (!$this->enabled()) {
            return null;
        }
        $points = array_map(fn(array $p): array => [round($p['lat'], 6), round($p['lon'], 6)], $pins);
        $file = hash('sha256', (string)json_encode([$this->tileUrl, $view, $points, self::WIDTH, self::HEIGHT])) . '.webp';
        $path = $this->dir . DS . $file;
        if (is_file($path)) {
            touch($path);
        } else {
            $image = $this->render($pins, $view);
            if ($image === null) {
                return null;
            }
            if (!is_dir($this->dir)) {
                mkdir($this->dir, 0770, true);
            }
            $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';
            if (!imagewebp($image, $tmp, 80)) {
                return null;
            }
            rename($tmp, $path);
        }

        return '/_map/' . $file;
    }

    /**
     * Deletes the images no page has used for $unused seconds. Rendering a page marks every
     * image it shows, so a full rebuild marks all of the live site's; previews mark theirs.
     *
     * @return int How many were deleted.
     */
    public function prune(int $unused = self::KEEP_UNUSED): int
    {
        $deleted = 0;
        foreach (glob($this->dir . DS . '*.webp') ?: [] as $file) {
            if ((int)filemtime($file) < time() - $unused && unlink($file)) {
                $deleted++;
            }
        }

        return $deleted;
    }

    /**
     * The place on openstreetmap.org, with a marker.
     */
    public static function link(float $lat, float $lon, int $zoom): string
    {
        return sprintf('https://www.openstreetmap.org/?mlat=%2$.5F&mlon=%3$.5F#map=%1$d/%2$.5F/%3$.5F', $zoom, $lat, $lon);
    }

    /**
     * Web Mercator: a longitude's pixel in the whole world at a zoom.
     */
    private static function x(float $lon, int $zoom): float
    {
        return ($lon + 180) / 360 * self::TILE * 2 ** $zoom;
    }

    /**
     * Web Mercator: a latitude's pixel in the whole world at a zoom.
     */
    private static function y(float $lat, int $zoom): float
    {
        $sin = sin(deg2rad(max(-85.05112878, min(85.05112878, $lat))));

        return (0.5 - log((1 + $sin) / (1 - $sin)) / (4 * M_PI)) * self::TILE * 2 ** $zoom;
    }

    /**
     * @param non-empty-list<array{lat: float, lon: float}> $pins
     * @param array{zoom: int, lat: float, lon: float} $view
     */
    private function render(array $pins, array $view): ?GdImage
    {
        $zoom = $view['zoom'];
        $tiles = 2 ** $zoom;
        $left = (int)floor(self::x($view['lon'], $zoom) - self::WIDTH / 2);
        $top = (int)floor(self::y($view['lat'], $zoom) - self::HEIGHT / 2);

        $image = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 232, 236, 240));
        for ($ty = (int)floor($top / self::TILE); $ty * self::TILE < $top + self::HEIGHT; $ty++) {
            if ($ty < 0 || $ty >= $tiles) {
                continue;
            }
            for ($tx = (int)floor($left / self::TILE); $tx * self::TILE < $left + self::WIDTH; $tx++) {
                $wrapped = ($tx % $tiles + $tiles) % $tiles;
                $url = str_replace(['{z}', '{x}', '{y}'], [(string)$zoom, (string)$wrapped, (string)$ty], (string)$this->tileUrl);
                $bytes = ($this->fetch)($url);
                // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- GD warns on bad input; checked below.
                $tile = $bytes === null ? false : @imagecreatefromstring($bytes);
                if (!$tile instanceof GdImage) {
                    return null; // No half maps: the theme shows the links instead.
                }
                imagecopy($image, $tile, $tx * self::TILE - $left, $ty * self::TILE - $top, 0, 0, self::TILE, self::TILE);
            }
        }
        $numbered = count($pins) > 1;
        foreach ($pins as $i => $pin) {
            $x = (int)round(self::x($pin['lon'], $zoom)) - $left;
            $y = (int)round(self::y($pin['lat'], $zoom)) - $top;
            $this->marker($image, $x, $y, $numbered ? (string)($i + 1) : null);
        }

        return $image;
    }

    /**
     * A pin: a white-rimmed dot with a soft shadow, numbered when the map has several (the theme
     * lists the places by number under the map).
     */
    private function marker(GdImage $image, int $x, int $y, ?string $number): void
    {
        imagealphablending($image, true);
        imagefilledellipse($image, $x, $y + 2, 32, 32, (int)imagecolorallocatealpha($image, 0, 0, 0, 100));
        imagefilledellipse($image, $x, $y, 30, 30, (int)imagecolorallocate($image, 255, 255, 255));
        imagefilledellipse($image, $x, $y, 22, 22, (int)imagecolorallocate($image, 15, 100, 169));
        if ($number !== null) {
            $font = 3;
            $left = $x - intdiv(imagefontwidth($font) * strlen($number), 2) + 1;
            $white = (int)imagecolorallocate($image, 255, 255, 255);
            imagestring($image, $font, $left, $y - intdiv(imagefontheight($font), 2), $number, $white);
        }
    }

    /**
     * One tile over HTTPS. Tile servers ask clients to say who they are.
     */
    private function download(string $url): ?string
    {
        try {
            $response = (new Client(['timeout' => 8]))->get($url, [], ['headers' => [
                'User-Agent' => 'Imprimatur (self-hosted website; static map made at publish)',
            ]]);
        } catch (Throwable) {
            return null;
        }

        return $response->isOk() ? $response->getStringBody() : null;
    }
}
