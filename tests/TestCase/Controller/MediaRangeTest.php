<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * Media files answer Range requests with 206: Safari plays and seeks a video only then. In the
 * container nginx serves the published files (bin/smoke-test.sh checks it there); this is the app's
 * own route, which the development server uses, on both doors.
 */
class MediaRangeTest extends TestCase
{
    use IntegrationTestTrait;

    private string $dir;
    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
        $sha = hash('sha256', self::class);
        $this->dir = DATA . 'media' . DS . 'public' . DS . $sha;
        mkdir($this->dir, 0770, true);
        file_put_contents($this->dir . DS . 'clip.mp4', str_repeat('0123456789', 100));
        $this->url = "/m/$sha/clip.mp4";
    }

    protected function tearDown(): void
    {
        unlink($this->dir . DS . 'clip.mp4');
        rmdir($this->dir);
        parent::tearDown();
    }

    private function fetch(string $door, ?string $range): void
    {
        $this->_request = [];
        $this->configRequest(['environment' => [
            'IMPRIMATUR_DOOR' => $door,
            'REMOTE_ADDR' => '192.168.50.30',
            'HTTP_HOST' => $door === 'admin' ? 'admin.example.test' : 'www.example.test',
        ]]);
        // The response reads the header from the server's environment.
        if ($range !== null) {
            $_SERVER['HTTP_RANGE'] = $range;
        }
        try {
            $this->get($this->url);
        } finally {
            unset($_SERVER['HTTP_RANGE']);
        }
    }

    public function testBothDoorsAnswerRangeRequests(): void
    {
        foreach (['public', 'admin'] as $door) {
            $this->fetch($door, null);
            $this->assertResponseCode(200, $door);
            $this->assertHeader('Accept-Ranges', 'bytes', $door);

            // What Safari asks first, then a part from the middle, then the end.
            foreach (['bytes=0-1' => 'bytes 0-1/1000', 'bytes=500-599' => 'bytes 500-599/1000', 'bytes=990-' => 'bytes 990-999/1000'] as $range => $sent) {
                $this->fetch($door, $range);
                $this->assertResponseCode(206, "$door $range");
                $this->assertHeader('Content-Range', $sent, "$door $range");
                $this->assertContentType('video/mp4');
            }

            $this->fetch($door, 'bytes=5000-');
            $this->assertResponseCode(416, $door);
        }
    }
}
