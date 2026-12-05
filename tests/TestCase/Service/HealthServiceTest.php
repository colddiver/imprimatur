<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\HealthService;
use Cake\TestSuite\TestCase;

class HealthServiceTest extends TestCase
{
    public function testHealthyWithMigratedDatabaseAndPageCache(): void
    {
        $dir = sys_get_temp_dir() . '/imprimatur-health-' . bin2hex(random_bytes(4));
        mkdir($dir . '/cache/site', 0770, true);
        touch($dir . '/cache/site/404.html');
        try {
            $service = new HealthService($dir . '/', 'test');
            $checks = $service->checks();
            $this->assertSame(['database' => true, 'data_writable' => true, 'page_cache' => true], $checks);
            $this->assertTrue($service->healthy($checks));
        } finally {
            unlink($dir . '/cache/site/404.html');
            rmdir($dir . '/cache/site');
            rmdir($dir . '/cache');
            rmdir($dir);
        }
    }

    public function testFailsWithoutPageCache(): void
    {
        $dir = sys_get_temp_dir() . '/imprimatur-health-' . bin2hex(random_bytes(4));
        mkdir($dir);
        try {
            $this->assertFalse((new HealthService($dir . '/', 'test'))->checks()['page_cache']);
        } finally {
            rmdir($dir);
        }
    }

    public function testFailsWhenDataDirMissing(): void
    {
        $service = new HealthService('/nonexistent/imprimatur-data', 'test');
        $checks = $service->checks();
        $this->assertFalse($checks['data_writable']);
        $this->assertFalse($service->healthy($checks));
    }

    public function testFailsWhenDatabaseUnknown(): void
    {
        $service = new HealthService(DATA, 'no_such_connection');
        $this->assertFalse($service->checks()['database']);
    }
}
