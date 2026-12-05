<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;

/**
 * Creating the first admin account on a fresh install.
 *
 * While there are no accounts, the container prints a one-time link at start-up. The token
 * behind it lives in DATA/secrets/setup_token (only its hash), expires after an hour, and is
 * deleted once the account exists. With an account in place the link does nothing.
 */
class SetupService
{
    private const TTL = 3600;

    public function __construct(private readonly string $secretsDir = DATA . 'secrets')
    {
    }

    public function needed(): bool
    {
        return $this->users()->find()->count() === 0;
    }

    /**
     * Creates a new token and returns the setup URL, or null when accounts already exist.
     */
    public function link(): ?string
    {
        if (!$this->needed()) {
            $this->forget();

            return null;
        }
        $token = bin2hex(random_bytes(32));
        if (!is_dir($this->secretsDir)) {
            mkdir($this->secretsDir, 0700, true);
        }
        $file = $this->file();
        file_put_contents($file, json_encode(['hash' => hash('sha256', $token), 'expires' => time() + self::TTL]));
        chmod($file, 0600);
        $base = rtrim((string)Configure::read('Imprimatur.adminUrl'), '/');

        return ($base !== '' ? $base : 'http://localhost:8081') . '/admin/setup/' . $token;
    }

    public function valid(string $token): bool
    {
        if (!$this->needed() || !is_file($this->file())) {
            return false;
        }
        $data = json_decode((string)file_get_contents($this->file()), true);

        return is_array($data)
            && (int)($data['expires'] ?? 0) > time()
            && hash_equals((string)($data['hash'] ?? ''), hash('sha256', $token));
    }

    /**
     * Creates the first admin from the setup form.
     *
     * @param array<string, mixed> $data username, email, password, password_confirm
     * @return array<string, mixed> Validation errors, empty on success.
     */
    public function createAdmin(string $token, array $data): array
    {
        if (!$this->valid($token)) {
            return ['token' => ['This setup link is no longer valid.']];
        }
        if (mb_strlen((string)($data['password'] ?? '')) < 12) {
            return ['password' => ['Use at least 12 characters.']];
        }
        if (($data['password'] ?? null) !== ($data['password_confirm'] ?? null)) {
            return ['password_confirm' => ['The passwords don\'t match.']];
        }
        $users = $this->users();
        $user = $users->newEntity([
            'username' => trim((string)($data['username'] ?? '')),
            'email' => trim((string)($data['email'] ?? '')),
            'password' => (string)$data['password'],
        ], ['accessibleFields' => ['username' => true, 'email' => true, 'password' => true]]);
        $user->set('role', 'admin');
        $user->set('is_superuser', true);
        $user->set('active', true);
        if (!$users->save($user)) {
            return $user->getErrors();
        }
        $this->forget();

        return [];
    }

    private function forget(): void
    {
        if (is_file($this->file())) {
            unlink($this->file());
        }
    }

    private function file(): string
    {
        return $this->secretsDir . DIRECTORY_SEPARATOR . 'setup_token';
    }

    private function users(): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get('CakeDC/Users.Users');
    }
}
