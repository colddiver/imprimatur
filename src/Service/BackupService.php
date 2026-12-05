<?php
declare(strict_types=1);

namespace App\Service;

use App\Database\Backup\BackupDriverInterface;
use App\Database\Backup\SqliteBackupDriver;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use RuntimeException;

/**
 * Database copies in DATA/backups: before each migration run (`pre-migrate`) and every night
 * (`nightly`). Each reason keeps its own newest copies, so nightly copies never push out the
 * one taken before an upgrade.
 */
class BackupService
{
    /**
     * @param string $dir Backup directory.
     * @param int $keep Number of backups to keep; older ones are deleted.
     * @param list<\App\Database\Backup\BackupDriverInterface> $drivers Available drivers.
     */
    public function __construct(
        private readonly string $dir = DATA . 'backups',
        private readonly int $keep = 10,
        private readonly array $drivers = [new SqliteBackupDriver()],
    ) {
    }

    /**
     * Backs up the given connection.
     *
     * @param string $reason Short label in the file name, for example `pre-migrate`.
     * @param string $connectionName Datasource name.
     * @return string|null Path of the backup, or null when there was nothing to back up.
     */
    public function backup(string $reason, string $connectionName = 'default'): ?string
    {
        if (!preg_match('/^[a-z0-9-]{1,40}$/', $reason)) {
            throw new RuntimeException('The reason must be 1-40 characters of a-z, 0-9 and dashes.');
        }

        /** @var \Cake\Database\Connection $connection */
        $connection = ConnectionManager::get($connectionName);
        $driver = $this->driverFor($connection);

        if (!is_dir($this->dir) && !mkdir($this->dir, 0770, true) && !is_dir($this->dir)) {
            throw new RuntimeException(sprintf('Cannot create %s.', $this->dir));
        }

        $target = sprintf(
            '%s/%s-%s-%s.%s',
            rtrim($this->dir, '/'),
            gmdate('Ymd\THis\Z'),
            $reason,
            bin2hex(random_bytes(3)),
            $driver->extension(),
        );
        if (!$driver->backup($connection, $target)) {
            return null;
        }
        $this->prune($reason, $driver->extension());

        return $target;
    }

    /**
     * Deletes all but the newest $keep backups taken for the same reason.
     */
    private function prune(string $reason, string $extension): void
    {
        $files = array_filter(
            glob(rtrim($this->dir, '/') . '/*.' . $extension) ?: [],
            fn(string $file): bool => (bool)preg_match('/^\d{8}T\d{6}Z-' . preg_quote($reason, '/') . '-[0-9a-f]{6}\./', basename($file)),
        );
        // Names start with a UTC timestamp, so name order is age order.
        rsort($files, SORT_STRING);
        foreach (array_slice($files, max(1, $this->keep)) as $old) {
            unlink($old);
        }
    }

    /**
     * @throws \RuntimeException When no driver supports the connection.
     */
    private function driverFor(Connection $connection): BackupDriverInterface
    {
        foreach ($this->drivers as $driver) {
            if ($driver->supports($connection)) {
                return $driver;
            }
        }

        throw new RuntimeException(sprintf(
            'No backup driver for %s. Back this database up with its own tools before upgrading.',
            $connection->getDriver()::class,
        ));
    }
}
