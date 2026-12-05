<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\BotService;
use App\Service\ChangesetException;
use Cake\Core\Configure;
use Cake\Http\Response;

/**
 * Bots (agents) and their API tokens. Admins only. A token is shown once.
 */
class BotsController extends AdminController
{
    public function index(): void
    {
        $this->set('bots', (new BotService())->all());
        $this->set('newToken', $this->request->getSession()->consume('Imprimatur.newToken'));
        $this->set('apiUrl', rtrim((string)Configure::read('Imprimatur.adminUrl'), '/') . '/api');
    }

    public function add(): ?Response
    {
        $this->request->allowMethod('post');
        try {
            $created = (new BotService())->create((string)$this->request->getData('name'));
            $this->request->getSession()->write('Imprimatur.newToken', [
                'name' => $created['bot']->get('name'),
                'token' => $created['token'],
            ]);
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/bots');
        }

        return $this->redirect('/admin/bots');
    }

    public function rotate(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $token = (new BotService())->rotate((int)$id);
        $bot = $this->fetchTable('Bots')->get((int)$id);
        $this->request->getSession()->write('Imprimatur.newToken', ['name' => $bot->get('name'), 'token' => $token]);

        return $this->redirect('/admin/bots');
    }

    public function revoke(string $id): ?Response
    {
        $this->request->allowMethod('post');
        (new BotService())->revoke((int)$id);
        $this->Flash->success('Token revoked. The bot\'s next call gets 401.');

        return $this->redirect('/admin/bots');
    }
}
