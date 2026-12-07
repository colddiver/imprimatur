<?php
declare(strict_types=1);

namespace App\Service;

use App\Notification\NotificationService;
use App\Theme\ThemeRegistry;
use Cake\Core\Configure;
use Cake\Database\Connection;
use Cake\Datasource\ConnectionManager;
use Composer\InstalledVersions;
use FilesystemIterator;
use PDO;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * What the admin's System page shows: the versions of Imprimatur and everything it runs on, the
 * database, the data volume and the installed packages. Read-only, and no secrets: no
 * passwords, tokens, connection strings or environment variables.
 */
class SystemInfoService
{
    /**
     * @param string $root The app's root (ROOT), holding composer.json, editor/ and webroot/.
     * @param string $dataDir The data volume (DATA).
     * @param string $connection Datasource name.
     */
    public function __construct(
        private readonly string $root = ROOT,
        private readonly string $dataDir = DATA,
        private readonly string $connection = 'default',
    ) {
    }

    /**
     * @return array<string, array<string, string>> Section title => label => value.
     */
    public function sections(): array
    {
        return [
            'Imprimatur' => $this->imprimatur(),
            'PHP and CakePHP' => $this->runtime(),
            'Database' => $this->database(),
            'Data volume' => $this->storage(),
            'Front end' => $this->frontEnd(),
        ];
    }

    /**
     * The installed Composer packages, direct dependencies first.
     *
     * @return list<array{name: string, version: string, direct: bool, dev: bool}>
     */
    public function packages(): array
    {
        $composer = $this->json($this->root . DS . 'composer.json');
        $direct = array_keys((array)($composer['require'] ?? []) + (array)($composer['require-dev'] ?? []));
        $packages = [];
        foreach (InstalledVersions::getAllRawData() as $data) {
            $rootName = $data['root']['name'] ?? null;
            foreach ($data['versions'] ?? [] as $name => $info) {
                // The app itself, and virtual packages (provided or replaced) that have no version.
                if ($name === $rootName || !isset($info['pretty_version']) || isset($packages[$name])) {
                    continue;
                }
                $packages[$name] = [
                    'name' => (string)$name,
                    'version' => (string)$info['pretty_version'],
                    'direct' => in_array($name, $direct, true),
                    'dev' => (bool)($info['dev_requirement'] ?? false),
                ];
            }
        }
        usort($packages, fn(array $a, array $b): int => [!$a['direct'], $a['dev'], $a['name']] <=> [!$b['direct'], $b['dev'], $b['name']]);

        return $packages;
    }

    /**
     * @return array<string, string>
     */
    private function imprimatur(): array
    {
        $theme = ThemeRegistry::active();

        return [
            'Version' => (string)(env('APP_VERSION') ?: 'dev (not a release image)'),
            'Theme' => sprintf('%s %s', $theme->title, $theme->version),
            'Debug mode' => Configure::read('debug') ? 'on (never on the live site)' : 'off',
            'Email' => Configure::read('Imprimatur.mail.enabled') ? 'configured' : 'not configured',
            'Telegram' => (new NotificationService())->enabled() ? 'configured' : 'not configured',
            'Time zone' => date_default_timezone_get(),
            'Server time' => date('Y-m-d H:i:s T'),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function runtime(): array
    {
        $gd = function_exists('gd_info') ? gd_info() : [];
        $formats = array_filter(
            ['JPEG' => 'JPEG Support', 'PNG' => 'PNG Support', 'WebP' => 'WebP Support', 'AVIF' => 'AVIF Support'],
            fn($key) => !empty($gd[$key]),
        );

        return [
            'PHP' => PHP_VERSION . ' (' . PHP_SAPI . ')',
            'CakePHP' => Configure::version(),
            'Operating system' => php_uname('s') . ' ' . php_uname('r') . ' ' . php_uname('m'),
            'GD' => $gd ? sprintf('%s: %s', $gd['GD Version'] ?? '?', implode(', ', array_keys($formats))) : 'missing',
            'ICU (intl)' => defined('INTL_ICU_VERSION') ? INTL_ICU_VERSION : 'missing',
            'PDO drivers' => implode(', ', class_exists('PDO') ? PDO::getAvailableDrivers() : []),
            'OPcache' => function_exists('opcache_get_status') && (opcache_get_status(false)['opcache_enabled'] ?? false) ? 'on' : 'off',
            'Memory limit' => (string)ini_get('memory_limit'),
            'Largest upload' => sprintf('%s (post_max_size %s)', ini_get('upload_max_filesize'), ini_get('post_max_size')),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function database(): array
    {
        try {
            $connection = ConnectionManager::get($this->connection);
            assert($connection instanceof Connection);
            $driver = $connection->getDriver();
            $name = substr((string)strrchr($driver::class, '\\'), 1);
            $rows = [
                'Engine' => $name . ' ' . $driver->version(),
            ];
            $database = (string)($connection->config()['database'] ?? '');
            if ($name === 'Sqlite' && is_file($database)) {
                $rows['File size'] = $this->bytes((int)filesize($database));
            }

            $applied = $connection->selectQuery(['version', 'migration_name'], 'cake_migrations')
                ->orderBy(['version' => 'DESC'])->execute()->fetchAll('assoc');
            $done = array_map(fn(array $row): string => (string)$row['version'], $applied);
            $files = glob($this->root . DS . 'config' . DS . 'Migrations' . DS . '*_*.php') ?: [];
            $pending = array_filter($files, fn(string $file): bool => !in_array(strtok(basename($file), '_'), $done, true));
            $rows['Migrations'] = sprintf(
                '%d applied, %s; latest %s',
                count($applied),
                $pending === [] ? 'none pending' : count($pending) . ' pending',
                $applied === [] ? 'none' : $applied[0]['migration_name'] . ' (' . $applied[0]['version'] . ')',
            );

            return $rows;
        } catch (Throwable $e) {
            return ['Engine' => 'unreachable: ' . $e->getMessage()];
        }
    }

    /**
     * @return array<string, string>
     */
    private function storage(): array
    {
        $data = rtrim($this->dataDir, DS);
        $free = is_dir($data) ? disk_free_space($data) : false;
        $total = is_dir($data) ? disk_total_space($data) : false;
        $backups = glob($data . DS . 'backups' . DS . '*.sqlite') ?: [];
        sort($backups);

        return [
            'Path' => $data,
            'Free space' => $free !== false && $total !== false
                ? sprintf('%s of %s', $this->bytes((int)$free), $this->bytes((int)$total))
                : 'unknown',
            'Media files' => $this->size($data . DS . 'media'),
            'Page cache' => $this->size($data . DS . 'cache'),
            'Database backups' => $backups === []
                ? 'none'
                : sprintf('%d, latest %s', count($backups), basename((string)end($backups))),
        ];
    }

    /**
     * Versions of the libraries the browser gets: AdminLTE, Bootstrap and its icons (admin),
     * Bootstrap (theme), the editor's
     * packages (from editor/package-lock.json, which ships in the image) and SortableJS.
     *
     * @return array<string, string>
     */
    private function frontEnd(): array
    {
        $rows = [
            'AdminLTE (admin)' => $this->header($this->root . '/webroot/css/admin/adminlte.min.css', '/AdminLTE\s+v(\S+)/'),
            'Bootstrap (admin)' => $this->header($this->root . '/webroot/js/bootstrap.bundle.min.js', '/Bootstrap\s+v(\S+)/'),
            'Bootstrap Icons (admin)' => $this->header(
                $this->root . '/webroot/css/admin/bootstrap-icons.min.css',
                '/Bootstrap Icons\s+v(\S+)/',
            ),
            'Bootstrap (theme)' => $this->header(ThemeRegistry::active()->path . 'webroot/css/bootstrap.min.css', '/Bootstrap\s+v(\S+)/'),
            'SortableJS' => $this->header($this->root . '/webroot/js/admin/sortable.min.js', '/Sortable\s+(\S+)/'),
        ];
        $lock = $this->json($this->root . '/editor/package-lock.json');
        foreach (array_keys((array)($lock['packages']['']['dependencies'] ?? [])) as $name) {
            $rows[(string)$name] = (string)($lock['packages']['node_modules/' . $name]['version'] ?? 'unknown');
        }

        return $rows;
    }

    /**
     * A version from the first lines of a file, or "not present".
     */
    private function header(string $file, string $pattern): string
    {
        $head = is_file($file) ? (string)file_get_contents($file, false, null, 0, 300) : '';

        return preg_match($pattern, $head, $m) ? $m[1] : 'not present';
    }

    /**
     * @return array<string, mixed>
     */
    private function json(string $file): array
    {
        $data = is_file($file) ? json_decode((string)file_get_contents($file), true) : null;

        return is_array($data) ? $data : [];
    }

    private function size(string $dir): string
    {
        if (!is_dir($dir)) {
            return 'none';
        }
        $bytes = 0;
        $count = 0;
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $bytes += $file->getSize();
                $count++;
            }
        }

        return sprintf('%s in %d %s', $this->bytes($bytes), $count, $count === 1 ? 'file' : 'files');
    }

    private function bytes(int $bytes): string
    {
        $units = ['bytes', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        $last = count($units) - 1;
        $value = (float)$bytes;
        while ($value >= 1024 && $i < $last) {
            $value /= 1024;
            $i++;
        }

        return $i === 0 ? $bytes . ' bytes' : sprintf('%.1f %s', $value, $units[$i]);
    }
}
