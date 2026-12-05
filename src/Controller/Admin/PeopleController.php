<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\ChangesetException;
use App\Service\PeopleService;
use Cake\Http\Response;

/**
 * People's accounts: create, set roles, reset passwords and authenticator apps, deactivate.
 * Admins only (config/permissions.php).
 */
class PeopleController extends AdminController
{
    protected ?string $defaultTable = '';

    public function index(): void
    {
        $this->set('people', (new PeopleService())->all());
        $this->set('roles', PeopleService::ROLES);
    }

    public function add(): ?Response
    {
        $this->request->allowMethod('post');
        $errors = (new PeopleService())->add((array)$this->request->getData());
        if ($errors) {
            $messages = [];
            foreach ($errors as $field => $list) {
                foreach ((array)$list as $message) {
                    $messages[] = $field . ': ' . (is_array($message) ? implode(', ', $message) : $message);
                }
            }
            $this->Flash->error(implode(' ', $messages));
        } else {
            $this->Flash->success('Account created. Their first sign-in sets up their authenticator app.');
        }

        return $this->redirect('/admin/people');
    }

    public function update(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $people = new PeopleService();
        $me = $this->userId();
        try {
            match ((string)$this->request->getData('do')) {
                'role' => $people->setRole($id, (string)$this->request->getData('role'), $me),
                'activate' => $people->setActive($id, true, $me),
                'deactivate' => $people->setActive($id, false, $me),
                'password' => $people->setPassword($id, (string)$this->request->getData('password')),
                'totp' => $people->resetTotp($id),
                'unlock' => $people->unlock($id),
                default => throw new ChangesetException('Unknown action.'),
            };
            $this->audit('people.' . (string)$this->request->getData('do'), null, ['user_id' => $id]);
            $this->Flash->success('Saved.');
        } catch (ChangesetException $e) {
            $this->Flash->error($e->getMessage());
        }

        return $this->redirect('/admin/people');
    }
}
