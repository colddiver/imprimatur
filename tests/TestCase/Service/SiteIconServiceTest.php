<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\SiteIconException;
use App\Service\SiteIconService;
use PHPUnit\Framework\TestCase;

class SiteIconServiceTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/imprimatur-icon-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        parent::tearDown();
    }

    private function image(int $width, int $height, string $type = 'png'): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 200, 30, 30));
        $file = (string)tempnam(sys_get_temp_dir(), 'icon');
        $type === 'png' ? imagepng($image, $file) : imagejpeg($image, $file);

        return $file;
    }

    public function testImprimaturIconByDefault(): void
    {
        $service = new SiteIconService($this->dir);
        $this->assertFalse($service->isCustom());
        foreach (array_keys(SiteIconService::FILES) as $name) {
            $this->assertFileExists((string)$service->path($name), $name);
            $this->assertStringContainsString('resources', (string)$service->path($name));
        }
        $this->assertNull($service->path('../config/app.php'));
    }

    public function testInstallMakesEverySizeFromACentreSquare(): void
    {
        $service = new SiteIconService($this->dir);
        $before = $service->version();
        $file = $this->image(900, 600, 'jpeg');
        $service->install($file);
        unlink($file);

        $this->assertTrue($service->isCustom());
        $this->assertNotSame($before, $service->version(), 'links change, so browsers fetch the new icon');
        foreach (['icon-192.png' => 192, 'icon-512.png' => 512, 'apple-touch-icon.png' => 180] as $name => $size) {
            $this->assertSame([$size, $size], array_slice((array)getimagesize((string)$service->path($name)), 0, 2), $name);
        }
        $ico = (string)file_get_contents((string)$service->path('favicon.ico'));
        $header = unpack('vreserved/vtype/vcount', $ico);
        $this->assertSame(['reserved' => 0, 'type' => 1, 'count' => 3], $header);

        $service->reset();
        $this->assertFalse($service->isCustom());
        $this->assertSame($before, $service->version());
    }

    public function testRefusesWhatIsNotAnImage(): void
    {
        $file = (string)tempnam(sys_get_temp_dir(), 'icon');
        file_put_contents($file, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        try {
            $this->expectException(SiteIconException::class);
            (new SiteIconService($this->dir))->install($file);
        } finally {
            unlink($file);
        }
    }

    public function testRefusesATinyImage(): void
    {
        $file = $this->image(32, 32);
        try {
            $this->expectException(SiteIconException::class);
            (new SiteIconService($this->dir))->install($file);
        } finally {
            unlink($file);
        }
    }
}
