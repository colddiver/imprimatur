<?php
declare(strict_types=1);

namespace App\Test\TestCase\Architecture;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Database portability rule: all queries go through the ORM and its query builder.
 *
 * Fails if application code passes SQL text to the connection or opens PDO itself. The only
 * exceptions are the per-engine backup drivers, listed below.
 */
class NoRawSqlTest extends TestCase
{
    private const ALLOWED = [
        'src/Database/Backup/SqliteBackupDriver.php',
    ];

    private const PATTERNS = [
        '/->\s*(execute|query|exec|prepare)\s*\(\s*[\'"]\s*(SELECT|INSERT|UPDATE|DELETE|CREATE|DROP|ALTER|PRAGMA|VACUUM|REPLACE|WITH|TRUNCATE)\b/i'
            => 'SQL text passed to the connection',
        '/->\s*(execute|query|exec|prepare)\s*\(\s*sprintf\s*\(/i' => 'SQL built with sprintf',
        '/new\s+\\\\?PDO\s*\(/i' => 'direct PDO connection',
        '/\bnewQuery\s*\(\s*\)\s*->\s*(raw|sql)\b/i' => 'raw query fragment',
    ];

    public function testNoRawSqlInApplicationCode(): void
    {
        $root = dirname(__DIR__, 3);
        $violations = [];

        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/src'));
        foreach ($files as $file) {
            if (!$file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if (in_array($relative, self::ALLOWED, true)) {
                continue;
            }
            $code = (string)file_get_contents($file->getPathname());
            foreach (self::PATTERNS as $pattern => $what) {
                if (preg_match($pattern, $code)) {
                    $violations[] = "$relative: $what";
                }
            }
        }

        $this->assertSame([], $violations, "Use the ORM. Raw SQL found:\n" . implode("\n", $violations));
    }
}
