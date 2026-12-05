<?php
declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Secrets the app generates for itself on first start and keeps in DATA/secrets.
 *
 * An environment variable of the same name in upper case (SECURITY_SALT for security_salt)
 * always wins. Otherwise the value is read from DATA/secrets/<name>, and created there, mode
 * 0600, if it doesn't exist yet. Creation is atomic, so two processes starting at once end up
 * with the same value.
 */
final class Secrets
{
    /**
     * @param string $name Secret name, lower case letters, digits and underscores.
     * @param string|null $dir Directory holding the secrets, DATA/secrets by default.
     * @return string The secret, 64 hex characters when generated.
     */
    public static function get(string $name, ?string $dir = null): string
    {
        if (!preg_match('/^[a-z0-9_]+$/', $name)) {
            throw new RuntimeException(sprintf('Invalid secret name "%s".', $name));
        }

        $fromEnv = getenv(strtoupper($name));
        if (is_string($fromEnv) && $fromEnv !== '') {
            return $fromEnv;
        }

        $dir = rtrim($dir ?? DATA . 'secrets', DIRECTORY_SEPARATOR);
        $file = $dir . DIRECTORY_SEPARATOR . $name;

        if (!is_file($file)) {
            self::create($dir, $file);
        }

        $value = trim((string)file_get_contents($file));
        if ($value === '') {
            throw new RuntimeException(sprintf('Secret file %s is empty.', $file));
        }

        return $value;
    }

    /**
     * Writes a new random secret, without ever replacing one that another process wrote first.
     */
    private static function create(string $dir, string $file): void
    {
        if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) {
            throw new RuntimeException(sprintf('Cannot create the secrets directory %s.', $dir));
        }

        $tmp = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $old = umask(0077);
        try {
            if (file_put_contents($tmp, bin2hex(random_bytes(32)) . "\n") === false) {
                throw new RuntimeException(sprintf('Cannot write the secret file %s.', $tmp));
            }
            chmod($tmp, 0600);
            // link() fails if the target exists, so a secret written first by another process wins.
            // phpcs:ignore Generic.PHP.NoSilencedErrors.Discouraged -- losing that race is expected.
            if (!@link($tmp, $file) && !is_file($file)) {
                throw new RuntimeException(sprintf('Cannot create the secret file %s.', $file));
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
            umask($old);
        }
    }
}
