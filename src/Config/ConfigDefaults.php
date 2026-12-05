<?php
declare(strict_types=1);

namespace App\Config;

use Cake\Console\ConsoleOutput;
use Cake\Database\Connection;
use Cake\Database\Driver\Sqlite;
use Cake\Log\Engine\ConsoleLog;
use Cake\Log\Engine\FileLog;

/**
 * Builds the parts of config/app.php that depend on the environment. A class rather than
 * functions in the config file, so loading the configuration twice can't redeclare anything.
 */
final class ConfigDefaults
{
    /**
     * Statements run on every new SQLite connection. Database-specific settings live here, in
     * configuration, and nowhere in the application code.
     *
     * @var list<string>
     */
    private const SQLITE_INIT = [
        'PRAGMA journal_mode = WAL',
        'PRAGMA busy_timeout = 5000',
        'PRAGMA foreign_keys = ON',
    ];

    /**
     * Connection settings for one datasource: SQLite with WAL and foreign keys when no URL is
     * given or the URL is a sqlite:// one, otherwise whatever the URL names.
     *
     * @param string|null $url Datasource URL, or null for the SQLite default.
     * @param string $sqlitePath Database file used when no URL is given.
     * @return array<string, mixed>
     */
    public static function datasource(?string $url, string $sqlitePath): array
    {
        $base = [
            'className' => Connection::class,
            'persistent' => false,
            'timezone' => 'UTC',
            'cacheMetadata' => true,
            'quoteIdentifiers' => true,
            'log' => false,
        ];
        if ($url === null || $url === '') {
            return $base + ['driver' => Sqlite::class, 'database' => $sqlitePath, 'init' => self::SQLITE_INIT];
        }
        if (str_starts_with($url, 'sqlite:')) {
            return $base + ['url' => $url, 'init' => self::SQLITE_INIT];
        }

        return $base + ['url' => $url, 'encoding' => 'utf8mb4'];
    }

    /**
     * Log engines: stderr in the container (so TrueNAS shows the logs), files otherwise.
     *
     * @param bool $toStderr Whether to log to stderr.
     * @return array<string, array<string, mixed>>
     */
    public static function logs(bool $toStderr): array
    {
        $engine = $toStderr
            ? ['className' => ConsoleLog::class, 'stream' => 'php://stderr', 'outputAs' => ConsoleOutput::PLAIN]
            : ['className' => FileLog::class, 'path' => LOGS];

        return [
            'debug' => $engine + ['file' => 'debug', 'scopes' => null, 'levels' => ['notice', 'info', 'debug']],
            'error' => $engine + [
                'file' => 'error',
                'scopes' => null,
                'levels' => ['warning', 'error', 'critical', 'alert', 'emergency'],
            ],
        ];
    }
}
