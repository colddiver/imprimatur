<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;

/**
 * Signs a person in for integration tests (a session identity, as after login and TOTP).
 */
trait AdminSessionTrait
{
    protected function signIn(string $role = 'admin'): EntityInterface
    {
        $user = $this->createAccount($role);
        $this->session(['Auth' => $user]);

        return $user;
    }

    /**
     * An account with the password "correct horse battery staple", not signed in.
     */
    protected function createAccount(string $role = 'editor'): EntityInterface
    {
        $users = FactoryLocator::get('Table')->get('CakeDC/Users.Users');
        $username = $role . '-' . bin2hex(random_bytes(3));
        $user = $users->newEntity(
            ['username' => $username, 'email' => $username . '@example.test', 'password' => 'correct horse battery staple'],
            ['accessibleFields' => ['*' => true]],
        );
        $user->set('role', $role);
        $user->set('active', true);
        $user->set('is_superuser', $role === 'admin');
        $users->saveOrFail($user);

        return $user;
    }
}
