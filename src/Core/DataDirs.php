<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * The layout of DATA, the one persistent directory (the TrueNAS dataset).
 */
final class DataDirs
{
    /**
     * Subdirectories of DATA and what they hold.
     */
    public const DIRS = [
        'db' => 'SQLite database',
        'media' => 'Media files, by SHA-256',
        'cache' => 'Rendered pages served by nginx',
        'backups' => 'Database copies taken before migrations',
        'secrets' => 'Generated secrets, mode 0700',
    ];

    /**
     * Creates any missing subdirectory. Cheap enough to run on every request (a stat per
     * directory), so a fresh or emptied volume always works.
     *
     * @param string $root DATA by default.
     */
    public static function ensure(string $root = DATA): void
    {
        foreach (array_keys(self::DIRS) as $dir) {
            $path = $root . $dir;
            if (is_dir($path)) {
                continue;
            }
            if (!mkdir($path, $dir === 'secrets' ? 0700 : 0770, true) && !is_dir($path)) {
                throw new RuntimeException(sprintf('Cannot create %s. Is the data volume writable?', $path));
            }
        }
    }
}
