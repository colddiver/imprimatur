<?php
declare(strict_types=1);

namespace App\Database\Backup;

use Cake\Database\Connection;
use Cake\Database\Driver\Sqlite;

/**
 * SQLite backups with VACUUM INTO: a consistent, compacted copy taken while the database stays
 * usable.
 */
class SqliteBackupDriver implements BackupDriverInterface
{
    /**
     * @inheritDoc
     */
    public function supports(Connection $connection): bool
    {
        return $connection->getDriver() instanceof Sqlite;
    }

    /**
     * @inheritDoc
     */
    public function backup(Connection $connection, string $target): bool
    {
        $database = (string)($connection->config()['database'] ?? '');
        if ($database === '' || $database === ':memory:' || !is_file($database) || filesize($database) === 0) {
            return false;
        }

        // Engine-specific by design; allowed by the raw-SQL check for this file only.
        $connection->execute('VACUUM INTO ?', [$target]);

        return true;
    }

    /**
     * @inheritDoc
     */
    public function extension(): string
    {
        return 'sqlite';
    }
}
