<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;

/**
 * Managing people's accounts (CakeDC/Users' users table): roles, passwords, TOTP resets.
 */
class PeopleService
{
    public const ROLES = ['editor', 'publisher', 'admin'];

    /**
     * How long a lockout lasts; the same as lockoutTimeInSeconds in config/users.php.
     */
    public const LOCKOUT_SECONDS = 30 * 60;

    /**
     * @param array<string, mixed> $data username, email, password, role
     * @return array<string, mixed> Validation errors, empty on success.
     */
    public function add(array $data): array
    {
        $role = (string)($data['role'] ?? 'editor');
        if (!in_array($role, self::ROLES, true)) {
            return ['role' => ['Unknown role.']];
        }
        if (mb_strlen((string)($data['password'] ?? '')) < 12) {
            return ['password' => ['Use at least 12 characters.']];
        }
        $users = $this->users();
        $user = $users->newEntity([
            'username' => trim((string)($data['username'] ?? '')),
            'email' => trim((string)($data['email'] ?? '')),
            'password' => (string)$data['password'],
        ], ['accessibleFields' => ['username' => true, 'email' => true, 'password' => true]]);
        $user->set('role', $role);
        $user->set('is_superuser', $role === 'admin');
        $user->set('active', true);

        return $users->save($user) ? [] : $user->getErrors();
    }

    /**
     * Changes a role. Nobody can change their own, so the last admin can't lock everyone out.
     */
    public function setRole(string $id, string $role, string $actingUserId): void
    {
        if ($id === $actingUserId) {
            throw new ChangesetException('You can\'t change your own role.');
        }
        if (!in_array($role, self::ROLES, true)) {
            throw new ChangesetException('Unknown role.');
        }
        $user = $this->get($id);
        $user->set('role', $role);
        $user->set('is_superuser', $role === 'admin');
        $this->users()->saveOrFail($user);
    }

    public function setActive(string $id, bool $active, string $actingUserId): void
    {
        if ($id === $actingUserId) {
            throw new ChangesetException('You can\'t deactivate yourself.');
        }
        $user = $this->get($id);
        $user->set('active', $active);
        $this->users()->saveOrFail($user);
    }

    public function setPassword(string $id, string $password): void
    {
        if (mb_strlen($password) < 12) {
            throw new ChangesetException('Use at least 12 characters.');
        }
        $user = $this->get($id);
        $user->set('password', $password);
        $this->users()->saveOrFail($user);
    }

    /**
     * Their next sign-in shows a new QR code (lost phone).
     */
    public function resetTotp(string $id): void
    {
        $user = $this->get($id);
        $user->set('secret', null);
        $user->set('secret_verified', false);
        $this->users()->saveOrFail($user);
    }

    /**
     * Lifts a lockout after too many wrong passwords (config/users.php), before it expires.
     */
    public function unlock(string $id): void
    {
        $user = $this->get($id);
        $user->set('lockout_time', null);
        $this->users()->saveOrFail($user);
        FactoryLocator::get('Table')->get('CakeDC/Users.FailedPasswordAttempts')->deleteAll(['user_id' => $id]);
    }

    /**
     * Whether too many wrong passwords have locked the account for now.
     */
    public static function isLocked(EntityInterface $user): bool
    {
        $since = $user->get('lockout_time');

        return $since !== null && $since->getTimestamp() > time() - self::LOCKOUT_SECONDS;
    }

    /**
     * @return iterable<\Cake\Datasource\EntityInterface>
     */
    public function all(): iterable
    {
        return $this->users()->find()->orderBy(['username' => 'ASC'])->all();
    }

    private function get(string $id): EntityInterface
    {
        $user = $this->users()->find()->where(['id' => $id])->first();

        return $user ?? throw new ChangesetException('No such account.');
    }

    private function users(): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get('CakeDC/Users.Users');
    }
}
