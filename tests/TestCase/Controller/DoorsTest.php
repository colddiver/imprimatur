<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\PageCacheService;
use App\Site\SiteStateFactory;
use App\Test\TestCase\AdminSessionTrait;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestCase;

/**
 * The public door, the admin door, the admin network check and the host check, end to end.
 */
class DoorsTest extends TestCase
{
    use AdminSessionTrait;
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.trustedProxies', ['172.16.0.0/12']);
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
    }

    /**
     * @param string $door public or admin
     * @param string $ip REMOTE_ADDR
     * @param array<string, string> $headers Extra headers
     */
    private function door(string $door, string $ip = '192.168.50.20', array $headers = []): void
    {
        $host = $door === 'admin' ? 'admin.example.test' : 'www.example.test';
        // configRequest() merges recursively; start clean so values don't pile up into arrays.
        $this->_request = [];
        $this->configRequest([
            'environment' => ['IMPRIMATUR_DOOR' => $door, 'REMOTE_ADDR' => $ip, 'HTTP_HOST' => $host],
            'headers' => $headers,
        ]);
    }

    public function testPublicSiteAnswers(): void
    {
        // The theme's 404 page, on the public door.
        $this->door('public', '203.0.113.9');
        $this->get('/definitely-not-a-page/');
        $this->assertResponseCode(404);
        $this->assertResponseContains('Page not found');
    }

    public function testAdminDoesNotExistOnPublicDoor(): void
    {
        foreach (['/admin', '/admin/', '/Admin', '/admin/dashboard', '/admin/dashboard/index'] as $url) {
            $this->door('public', '192.168.50.20');
            $this->get($url);
            $this->assertResponseCode(404, $url);
        }
    }

    public function testRequestWithoutDoorIsPublic(): void
    {
        $this->configRequest(['environment' => ['REMOTE_ADDR' => '192.168.50.20', 'HTTP_HOST' => 'www.example.test']]);
        $this->get('/admin');
        $this->assertResponseCode(404);
    }

    public function testDoorCannotBeSetWithAHeader(): void
    {
        $this->configRequest([
            'environment' => ['REMOTE_ADDR' => '192.168.50.20', 'HTTP_HOST' => 'www.example.test'],
            'headers' => ['Imprimatur-Door' => 'admin', 'X-Imprimatur-Door' => 'admin'],
        ]);
        $this->get('/admin');
        $this->assertResponseCode(404);
    }

    public function testAdminFromTheLan(): void
    {
        $this->signIn();
        $this->door('admin', '192.168.50.20');
        $this->get('/admin');
        $this->assertResponseOk();
        $this->assertResponseContains('Changesets');
    }

    public function testAdminRefusedFromOutside(): void
    {
        $this->door('admin', '203.0.113.9');
        $this->get('/admin');
        $this->assertResponseCode(403);
    }

    public function testAdminThroughTrustedProxyUsesForwardedClient(): void
    {
        $this->signIn();
        $this->door('admin', '172.17.0.1', ['X-Forwarded-For' => '192.168.50.20']);
        $this->get('/admin');
        $this->assertResponseOk();

        $this->door('admin', '172.17.0.1', ['X-Forwarded-For' => '203.0.113.9']);
        $this->get('/admin');
        $this->assertResponseCode(403);
    }

    public function testForgedForwardedForFromUntrustedClientIsIgnored(): void
    {
        $this->door('admin', '203.0.113.9', ['X-Forwarded-For' => '192.168.50.20']);
        $this->get('/admin');
        $this->assertResponseCode(403);
    }

    public function testLeftmostForwardedForEntryIsIgnored(): void
    {
        // The client sent "192.168.50.20" itself; the proxy appended the real address.
        $this->door('admin', '172.17.0.1', ['X-Forwarded-For' => '192.168.50.20, 203.0.113.9']);
        $this->get('/admin');
        $this->assertResponseCode(403);
    }

    public function testLoopbackAlwaysAllowedOnAdminDoor(): void
    {
        (new PageCacheService())->rebuild((new SiteStateFactory())->published());
        $this->door('admin', '127.0.0.1');
        $this->get('/healthz');
        $this->assertResponseOk();
    }

    public function testWrongHostRefusedInProduction(): void
    {
        Configure::write('debug', false);
        $this->configRequest([
            'environment' => ['IMPRIMATUR_DOOR' => 'public', 'REMOTE_ADDR' => '203.0.113.9', 'HTTP_HOST' => 'evil.test'],
        ]);
        $this->get('/');
        $this->assertResponseCode(400);
    }

    public function testAdminHostRefusedOnPublicDoor(): void
    {
        Configure::write('debug', false);
        $this->configRequest([
            'environment' => [
                'IMPRIMATUR_DOOR' => 'public',
                'REMOTE_ADDR' => '192.168.50.20',
                'HTTP_HOST' => 'admin.example.test',
            ],
        ]);
        $this->get('/');
        $this->assertResponseCode(400);
    }

    public function testUnsetSiteUrlIsAnErrorInProduction(): void
    {
        Configure::write('debug', false);
        Configure::write('Imprimatur.siteUrl', '');
        $this->door('public', '203.0.113.9');
        $this->get('/');
        $this->assertResponseCode(500);
    }

    public function testHealthIgnoresHostSoTheContainerCanCallIt(): void
    {
        (new PageCacheService())->rebuild((new SiteStateFactory())->published());
        Configure::write('debug', false);
        $this->configRequest([
            'environment' => ['IMPRIMATUR_DOOR' => 'public', 'REMOTE_ADDR' => '127.0.0.1', 'HTTP_HOST' => '127.0.0.1'],
        ]);
        $this->get('/healthz');
        $this->assertResponseOk();
        $this->assertContentType('application/json');
        $this->assertResponseContains('"status":"ok"');
    }

    public function testNoFallbackRoutes(): void
    {
        foreach (['/home/index', '/health/index', '/site/show', '/pages/display'] as $url) {
            $this->door('public', '203.0.113.9');
            $this->get($url);
            $this->assertResponseCode(404, $url);
            $this->assertResponseContains('Page not found', $url);
        }
    }
}
