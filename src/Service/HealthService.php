<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\ConnectionManager;
use Throwable;

/**
 * Checks behind GET /healthz, used by the container's HEALTHCHECK and by TrueNAS.
 */
class HealthService
{
    /**
     * @param string $dataDir Persistent data directory (DATA).
     * @param string $connection Datasource name.
     */
    public function __construct(
        private readonly string $dataDir = DATA,
        private readonly string $connection = 'default',
    ) {
    }

    /**
     * Runs every check.
     *
     * @return array<string, bool> Check name => passed.
     */
    public function checks(): array
    {
        return [
            'database' => $this->database(),
            'data_writable' => is_dir($this->dataDir) && is_writable($this->dataDir),
            // Built by the entrypoint before the services start, and after every publish.
            'page_cache' => is_file(rtrim($this->dataDir, '/') . '/cache/site/404.html'),
        ];
    }

    /**
     * True when every check passes.
     *
     * @param array<string, bool> $checks Result of checks().
     */
    public function healthy(array $checks): bool
    {
        return !in_array(false, $checks, true);
    }

    /**
     * The database answers and has been migrated (it has tables).
     */
    private function database(): bool
    {
        try {
            /** @var \Cake\Database\Connection $connection */
            $connection = ConnectionManager::get($this->connection);

            return $connection->getSchemaCollection()->listTables() !== [];
        } catch (Throwable) {
            return false;
        }
    }
}
