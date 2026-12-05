<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\BackupService;
use Cake\Database\Driver\Sqlite;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\TestCase;
use RuntimeException;

class BackupServiceTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/imprimatur-backups-' . bin2hex(random_bytes(4));
        /** @var \Cake\Database\Connection $connection */
        $connection = ConnectionManager::get('test');
        if (!$connection->getDriver() instanceof Sqlite) {
            $this->markTestSkipped('Backups are only implemented for SQLite so far.');
        }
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

    public function testBackupAndPrune(): void
    {
        $service = new BackupService($this->dir, 2);
        $paths = [];
        for ($i = 0; $i < 3; $i++) {
            $paths[] = $service->backup('pre-migrate', 'test');
            usleep(1_100_000); // Names have one-second resolution.
        }

        $this->assertNotNull($paths[2]);
        $this->assertFileExists((string)$paths[2]);
        $this->assertGreaterThan(0, filesize((string)$paths[2]));
        $this->assertFileDoesNotExist((string)$paths[0], 'the oldest backup is pruned');
        $this->assertCount(2, glob($this->dir . '/*.sqlite') ?: []);
    }

    public function testEachReasonKeepsItsOwnCopies(): void
    {
        $service = new BackupService($this->dir, 1);
        $before = $service->backup('pre-migrate', 'test');
        $service->backup('nightly', 'test');
        usleep(1_100_000);
        $service->backup('nightly', 'test');

        $this->assertFileExists((string)$before, 'nightly copies don\'t prune the pre-migration one');
        $this->assertCount(1, glob($this->dir . '/*-nightly-*.sqlite') ?: []);
    }

    public function testRejectsBadReason(): void
    {
        $this->expectException(RuntimeException::class);
        (new BackupService($this->dir))->backup('../x', 'test');
    }
}
