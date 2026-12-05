<?php
declare(strict_types=1);

namespace App\Database\Backup;

use Cake\Database\Connection;

/**
 * Writes a consistent copy of a database to a file. One implementation per database engine:
 * this is one of the few places where engine-specific statements are allowed.
 */
interface BackupDriverInterface
{
    /**
     * Whether this driver can back up the given connection.
     */
    public function supports(Connection $connection): bool;

    /**
     * Writes the backup to $target, which must not exist yet.
     *
     * @return bool False when there was nothing to back up (no database yet).
     */
    public function backup(Connection $connection, string $target): bool;

    /**
     * File extension for backups made by this driver, without the dot.
     */
    public function extension(): string;
}
