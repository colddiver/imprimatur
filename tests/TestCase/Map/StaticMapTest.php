<?php
declare(strict_types=1);

namespace App\Test\TestCase\Map;

use App\Map\StaticMap;
use PHPUnit\Framework\TestCase;

class StaticMapTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = TMP . 'tests-maps-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
    }

    private static function tile(): string
    {
        $image = imagecreatetruecolor(256, 256);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 120, 170, 210));
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }

    public function testMakesTheImageOnceFromTheTilesAroundThePlace(): void
    {
        $asked = [];
        $map = new StaticMap('https://tiles.example.com/{z}/{x}/{y}.png', $this->dir, function (string $url) use (&$asked): string {
            $asked[] = $url;

            return self::tile();
        });

        $pins = [['lat' => 45.5, 'lon' => -73.6]];
        $view = StaticMap::view($pins);
        $this->assertSame(['zoom' => 14, 'lat' => 45.5, 'lon' => -73.6], $view);
        $url = $map->image($pins, $view);
        $this->assertNotNull($url);
        $this->assertMatchesRegularExpression('#^/_map/[0-9a-f]{64}\.webp$#', $url);
        $file = $this->dir . '/' . basename($url);
        $this->assertFileExists($file);
        $size = getimagesize($file);
        $this->assertSame([StaticMap::WIDTH, StaticMap::HEIGHT], [$size[0] ?? 0, $size[1] ?? 0]);

        // 1280 × 560 px spans 6 × 4 tiles at most, all at zoom 14 around the place.
        $this->assertLessThanOrEqual(24, count($asked));
        $this->assertGreaterThanOrEqual(15, count($asked));
        foreach ($asked as $tileUrl) {
            $this->assertMatchesRegularExpression('#^https://tiles\.example\.com/14/\d+/\d+\.png$#', $tileUrl);
        }
        // The tile under the place: x = (lon + 180) / 360 × 2^14.
        $this->assertContains('https://tiles.example.com/14/4842/5861.png', $asked);

        // Once made, reused: no tile is fetched again.
        $count = count($asked);
        touch($file, time() - 3600);
        $this->assertSame($url, $map->image($pins, $view));
        $this->assertCount($count, $asked);
        // ... and marked as used.
        clearstatcache();
        $this->assertGreaterThan(time() - 60, filemtime($file));
    }

    public function testTilesWrapAroundTheDateLine(): void
    {
        $asked = [];
        $map = new StaticMap('https://tiles.example.com/{z}/{x}/{y}.png', $this->dir, function (string $url) use (&$asked): string {
            $asked[] = $url;

            return self::tile();
        });
        $pins = [['lat' => 0.0, 'lon' => 179.99]];
        $this->assertNotNull($map->image($pins, StaticMap::view($pins, 3)));
        foreach ($asked as $tileUrl) {
            $this->assertMatchesRegularExpression('#/3/[0-7]/[0-7]\.png$#', $tileUrl);
        }
    }

    public function testNoHalfMapsWhenATileFails(): void
    {
        $map = new StaticMap('https://tiles.example.com/{z}/{x}/{y}.png', $this->dir, fn(string $url): ?string => null);
        $this->assertTrue($map->enabled());
        $pins = [['lat' => 45.5, 'lon' => -73.6]];
        $this->assertNull($map->image($pins, StaticMap::view($pins)));
        $this->assertSame([], glob($this->dir . '/*') ?: []);
    }

    public function testOffWithoutATileAddress(): void
    {
        $map = new StaticMap('none', $this->dir, function (): never {
            $this->fail('No tile is fetched when maps are off.');
        });
        $this->assertFalse($map->enabled());
        $pins = [['lat' => 45.5, 'lon' => -73.6]];
        $this->assertNull($map->image($pins, StaticMap::view($pins)));
    }

    public function testLinksToThePlaceOnOpenStreetMap(): void
    {
        $this->assertSame(
            'https://www.openstreetmap.org/?mlat=45.50000&mlon=-73.60000#map=14/45.50000/-73.60000',
            StaticMap::link(45.5, -73.6, 14),
        );
    }

    public function testSeveralPinsAreFittedAndCentered(): void
    {
        // Two places about 7 km apart: they fit at a city zoom, centered between them.
        $pins = [['lat' => 45.5036, 'lon' => -73.5263], ['lat' => 45.4720, 'lon' => -73.6050]];
        $view = StaticMap::view($pins);
        $this->assertSame(13, $view['zoom']);
        $this->assertEqualsWithDelta(45.4878, $view['lat'], 0.001);
        $this->assertEqualsWithDelta(-73.56565, $view['lon'], 0.0001);
        // Farther apart, farther out; a zoom given is kept.
        $this->assertLessThan(8, StaticMap::view([['lat' => 45.5, 'lon' => -73.6], ['lat' => 48.85, 'lon' => 2.35]])['zoom']);
        $this->assertSame(15, StaticMap::view($pins, 15)['zoom']);
    }

    public function testImagesUnusedForAWeekArePruned(): void
    {
        mkdir($this->dir, 0770, true);
        file_put_contents($this->dir . '/old.webp', 'x');
        touch($this->dir . '/old.webp', time() - StaticMap::KEEP_UNUSED - 60);
        file_put_contents($this->dir . '/recent.webp', 'x');
        touch($this->dir . '/recent.webp', time() - 86400);

        $this->assertSame(1, (new StaticMap('none', $this->dir))->prune());
        $this->assertFileDoesNotExist($this->dir . '/old.webp');
        $this->assertFileExists($this->dir . '/recent.webp');
    }
}
