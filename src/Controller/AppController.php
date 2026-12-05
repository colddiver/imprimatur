<?php
declare(strict_types=1);

namespace App\Controller;

use App\Http\Door;
use Cake\Controller\Controller;
use Cake\Event\EventInterface;

/**
 * Base controller. On the admin door it loads the login components (CakeDC/Users), whose
 * middleware only runs there; on the public door nothing about accounts exists.
 */
class AppController extends Controller
{
    public function initialize(): void
    {
        parent::initialize();
        $this->loadComponent('Flash');

        if (Door::fromRequest($this->request) === Door::Admin) {
            $this->loadComponent('CakeDC/Users.Setup');
        }
    }

    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        // The admin and the account pages share the admin look, independent of the site's theme.
        if ($this->request->getParam('prefix') === 'Admin' || $this->request->getParam('plugin') === 'CakeDC/Users') {
            if ($this->viewBuilder()->getLayout() === null) {
                $this->viewBuilder()->setLayout('admin');
            }
            $this->viewBuilder()->addHelper('Form', ['templates' => 'bootstrap_form']);
        }
    }
}
