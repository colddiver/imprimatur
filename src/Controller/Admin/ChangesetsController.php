<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Notification\NotificationService;
use App\Service\AuthorNames;
use App\Service\ChangesetException;
use App\Service\ChangesetReview;
use App\Service\CheckRunner;
use App\Service\PublishService;
use App\Site\SiteStateFactory;
use Cake\Datasource\FactoryLocator;
use Cake\Http\Response;

/**
 * Reviewing, publishing and reverting changesets.
 */
class ChangesetsController extends AdminController
{
    /**
     * Changesets waiting for review, open ones, and recent publishes.
     */
    public function index(): void
    {
        $changesets = FactoryLocator::get('Table')->get('Changesets');
        $this->set('inReview', $changesets->find()->where(['state' => 'in_review'])->orderBy(['submitted' => 'DESC'])->all());
        $this->set('open', $changesets->find()->where(['state' => 'open'])->orderBy(['modified' => 'DESC'])->all());
        $this->set('published', $changesets->find()->where(['state' => 'published'])->orderBy(['published' => 'DESC'])->limit(15)->all());
        $this->set('pageCount', count((new SiteStateFactory())->published()->visibleNodes()));
    }

    public function add(): ?Response
    {
        $this->request->allowMethod('post');
        $title = trim((string)$this->request->getData('title'));
        try {
            $changeset = $this->changesets->create(
                $title === '' ? 'Untitled changes' : $title,
                (string)$this->request->getData('description') ?: null,
                $this->author(),
            );
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets');
        }
        $this->selectChangeset((int)$changeset->get('id'));
        $this->Flash->success('Changeset created. Edits to pages, menus and media now go into it.');

        return $this->redirect('/admin/changesets/' . $changeset->get('id'));
    }

    public function view(string $id): void
    {
        $changeset = $this->changesets->get((int)$id);
        $editable = in_array($changeset->get('state'), ['open', 'in_review'], true);
        $this->set('changeset', $changeset);
        $this->set('items', (new ChangesetReview())->items((int)$id));
        $this->set('checks', $editable ? (new CheckRunner())->run((int)$id) : []);
        $this->set('editable', $editable);
        $this->set('canPublish', in_array($this->role(), ['publisher', 'admin'], true));
        $this->set('publishRefusal', $editable ? PublishService::refusal($changeset, $this->userId()) : null);
        $this->set('publish', FactoryLocator::get('Table')->get('Publishes')->find()->where(['changeset_id' => (int)$id])->first());
        $this->set('authorName', AuthorNames::of((string)$changeset->get('author_kind'), $changeset->get('author_id')));
    }

    public function select(string $id): ?Response
    {
        $this->request->allowMethod('post');
        try {
            $this->changesets->editable((int)$id);
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets');
        }
        $this->selectChangeset((int)$id);
        $this->Flash->success('You are now working in this changeset.');

        return $this->redirect('/admin/changesets/' . (int)$id);
    }

    public function submit(string $id): ?Response
    {
        $this->request->allowMethod('post');
        try {
            $this->changesets->submit((int)$id);
            $this->audit('changeset.submit', (int)$id);
            (new NotificationService())->changesetSubmitted((int)$id);
            $this->Flash->success('Marked ready for review.');
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets/' . (int)$id);
        }

        return $this->redirect('/admin/changesets/' . (int)$id);
    }

    public function abandon(string $id): ?Response
    {
        $this->request->allowMethod('post');
        try {
            $this->changesets->abandon((int)$id);
            $this->audit('changeset.abandon', (int)$id);
            $this->Flash->success('Changeset abandoned. Nothing was published.');
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets/' . (int)$id);
        }

        return $this->redirect('/admin/changesets');
    }

    public function publish(string $id): ?Response
    {
        $this->request->allowMethod('post');
        try {
            (new PublishService())->publish((int)$id, $this->userId());
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets/' . (int)$id);
        }
        $this->audit('changeset.publish', (int)$id);
        (new NotificationService())->changesetPublished((int)$id, $this->userId());
        $this->request->getSession()->delete(self::SESSION_CHANGESET);
        $this->Flash->success('Published. The site is updated.');

        return $this->redirect('/admin/changesets/' . (int)$id);
    }

    public function removeItem(string $id): ?Response
    {
        $this->request->allowMethod('post');
        try {
            $this->changesets->removeItem((int)$id, (int)$this->request->getData('item_id'));
            $this->Flash->success('Change removed from the changeset.');
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets/' . (int)$id);
        }

        return $this->redirect('/admin/changesets/' . (int)$id);
    }

    /**
     * Settles a conflict on one change: keep this changeset's version, or the live one.
     */
    public function resolve(string $id): ?Response
    {
        $this->request->allowMethod('post');
        $choice = (string)$this->request->getData('choice');
        try {
            $this->changesets->resolveConflict((int)$id, (int)$this->request->getData('item_id'), $choice);
            $this->audit('changeset.resolve', (int)$id, ['item_id' => (int)$this->request->getData('item_id'), 'choice' => $choice]);
            $this->Flash->success($choice === 'live'
                ? 'The live version stays; this change was dropped.'
                : 'This changeset\'s version will replace the live one.');
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/changesets/' . (int)$id);
        }

        return $this->redirect('/admin/changesets/' . (int)$id);
    }

    public function revert(string $publishId): ?Response
    {
        $this->request->allowMethod('post');
        $id = (new PublishService())->revert((int)$publishId, $this->author());
        $this->audit('changeset.revert', $id, ['publish_id' => (int)$publishId]);
        $this->selectChangeset($id);
        $this->Flash->success('A revert changeset was created. Review it and publish it to restore the site.');

        return $this->redirect('/admin/changesets/' . $id);
    }
}
