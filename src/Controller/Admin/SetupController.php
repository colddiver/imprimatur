<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\SetupService;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * The first-admin form, reached through the one-time link the container prints.
 */
class SetupController extends AppController
{
    /**
     * No table: the name would also clash with the login stack's Setup component.
     */
    protected ?string $defaultTable = '';

    public function index(string $token): ?Response
    {
        $setup = new SetupService();
        if (!$setup->valid($token)) {
            throw new NotFoundException('This setup link is no longer valid.');
        }
        $errors = [];
        if ($this->request->is('post')) {
            $errors = $setup->createAdmin($token, (array)$this->request->getData());
            if ($errors === []) {
                $this->Flash->success('Account created. Sign in; you will then set up your authenticator app.');

                return $this->redirect('/admin/login');
            }
        }
        $this->set('errors', $errors);
        $this->set('data', (array)$this->request->getData());

        return null;
    }
}
