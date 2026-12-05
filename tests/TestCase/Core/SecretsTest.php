<?php
declare(strict_types=1);

namespace App\Test\TestCase\Core;

use App\Core\Secrets;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class SecretsTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/imprimatur-secrets-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        if (is_dir($this->dir)) {
            rmdir($this->dir);
        }
        putenv('TEST_SECRET');
    }

    public function testGeneratesOnceAndReuses(): void
    {
        $first = Secrets::get('test_secret', $this->dir);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $first);
        $this->assertSame($first, Secrets::get('test_secret', $this->dir));
        $this->assertSame('0600', substr(sprintf('%o', fileperms($this->dir . '/test_secret')), -4));
        $this->assertSame('0700', substr(sprintf('%o', fileperms($this->dir)), -4));
    }

    public function testEnvironmentWins(): void
    {
        putenv('TEST_SECRET=from-env');
        $this->assertSame('from-env', Secrets::get('test_secret', $this->dir));
        $this->assertFileDoesNotExist($this->dir . '/test_secret');
    }

    public function testRejectsPathsInName(): void
    {
        $this->expectException(RuntimeException::class);
        Secrets::get('../etc/passwd', $this->dir);
    }
}
