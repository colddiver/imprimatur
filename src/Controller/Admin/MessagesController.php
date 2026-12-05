<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Contact\ContactForm;
use App\Contact\ContactService;
use Cake\Datasource\EntityInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\I18n\DateTime;

/**
 * Messages sent through the site's contact form: read, mark handled, delete. Admins only
 * (config/permissions.php): they hold people's addresses and privacy requests. Messages older
 * than the retention period (Settings) are deleted here and nightly.
 */
class MessagesController extends AdminController
{
    public function index(): void
    {
        $service = new ContactService();
        $service->purge();

        $show = $this->request->getQuery('show') === 'all' ? 'all' : 'new';
        $query = $this->fetchTable('ContactMessages')->find()->orderBy(['created' => 'DESC', 'id' => 'DESC'])->limit(500);
        if ($show === 'new') {
            $query->where(['handled IS' => null]);
        }
        $this->set('messages', $query->all());
        $this->set('show', $show);
        $this->set('subjects', ContactForm::SUBJECTS);
        $this->set('retentionDays', $service->retentionDays());
    }

    public function view(string $id): void
    {
        $this->set('message', $this->message($id));
        $this->set('subjects', ContactForm::SUBJECTS);
        $this->set('retentionDays', (new ContactService())->retentionDays());
    }

    /**
     * Marks a message handled, or new again.
     */
    public function handle(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $message = $this->message($id);
        $handled = $message->get('handled') === null;
        $message->set('handled', $handled ? DateTime::now() : null);
        $message->set('handled_by', $handled ? $this->userId() : null);
        $this->fetchTable('ContactMessages')->saveOrFail($message);
        $this->audit($handled ? 'message.handled' : 'message.reopened', null, ['message_id' => (int)$id]);
        $this->Flash->success($handled ? 'Marked as handled.' : 'Marked as new again.');

        return $this->redirect($handled ? '/admin/messages' : '/admin/messages/' . (int)$id);
    }

    public function delete(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $this->fetchTable('ContactMessages')->deleteOrFail($this->message($id));
        $this->audit('message.delete', null, ['message_id' => (int)$id]);
        $this->Flash->success('Message deleted.');

        return $this->redirect('/admin/messages');
    }

    private function message(string $id): EntityInterface
    {
        $message = $this->fetchTable('ContactMessages')->find()->where(['id' => (int)$id])->first();
        if ($message === null) {
            throw new NotFoundException('No such message (it may have been deleted).');
        }

        return $message;
    }
}
