<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Entity\Changeset;
use App\Network\ClientIp;
use App\Payment\Prices;
use App\Service\AdminBadges;
use App\Service\AuditService;
use App\Service\Author;
use App\Service\ChangesetException;
use App\Service\ChangesetService;
use Cake\Core\Configure;
use Cake\Event\EventInterface;
use Cake\Http\Exception\ForbiddenException;
use Cake\Http\Response;

/**
 * Base for admin pages: who is signed in, and the changeset they are working in (kept in the
 * session, so editing pages, menus and media always lands in a changeset).
 */
abstract class AdminController extends AppController
{
    protected const SESSION_CHANGESET = 'Imprimatur.changeset';

    protected ChangesetService $changesets;

    public function initialize(): void
    {
        parent::initialize();
        $this->changesets = new ChangesetService();
    }

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $user = $this->currentUser();
        $this->set('currentUser', $user);
        $this->set('currentChangeset', $this->currentChangeset());
        $this->set('paymentsEnabled', Prices::enabledInSettings());
    }

    /**
     * The menu's badges, counted after the action so they show what it changed.
     */
    public function beforeRender(EventInterface $event): void
    {
        parent::beforeRender($event);
        $user = $this->currentUser();
        if ($user === null) {
            return;
        }
        $changeset = $this->currentChangeset();
        $this->set('currentChangeset', $changeset);
        $this->set('badges', (new AdminBadges())->counts(
            $this->role(),
            $changeset === null ? null : (int)$changeset->get('id'),
            Prices::enabledInSettings(),
        ));
    }

    /**
     * The signed-in person as an array (id, username, email, role), or null.
     *
     * @return array<string, mixed>|null
     */
    protected function currentUser(): ?array
    {
        $identity = $this->request->getAttribute('identity');
        if ($identity === null) {
            return null;
        }
        $data = $identity->getOriginalData();

        return is_object($data) && method_exists($data, 'toArray') ? $data->toArray() : (array)$data;
    }

    protected function author(): Author
    {
        return Author::user($this->userId());
    }

    protected function userId(): string
    {
        $user = $this->currentUser() ?? throw new ForbiddenException();

        return (string)($user['id'] ?? throw new ForbiddenException());
    }

    protected function role(): string
    {
        return (string)($this->currentUser()['role'] ?? '');
    }

    /**
     * The changeset being worked in, if it is still open or in review.
     */
    protected function currentChangeset(): ?Changeset
    {
        $id = $this->request->getSession()->read(self::SESSION_CHANGESET);
        if ($id === null) {
            return null;
        }
        try {
            return $this->changesets->editable((int)$id);
        } catch (ChangesetException) {
            $this->request->getSession()->delete(self::SESSION_CHANGESET);

            return null;
        }
    }

    protected function selectChangeset(int $id): void
    {
        $this->request->getSession()->write(self::SESSION_CHANGESET, $id);
    }

    /**
     * The current changeset, or a new one named after what is being done.
     */
    protected function workingChangeset(string $titleIfNew): Changeset
    {
        $changeset = $this->currentChangeset();
        if ($changeset === null) {
            $changeset = $this->changesets->create($titleIfNew, null, $this->author());
            $this->selectChangeset((int)$changeset->get('id'));
            $this->Flash->info(sprintf('Started a new changeset, "%s". Nothing is live until it is published.', $titleIfNew));
        }

        return $changeset;
    }

    /**
     * Records an action in the audit log.
     *
     * @param array<string, mixed> $details
     */
    protected function audit(string $action, ?int $changesetId = null, array $details = []): void
    {
        /** @var list<string> $proxies */
        $proxies = (array)Configure::read('Imprimatur.trustedProxies', []);
        (new AuditService())->record($this->author(), $action, $changesetId, $details, ClientIp::of($this->request, $proxies));
    }

    /**
     * Shows a changeset error to the person and returns to where they were.
     */
    protected function failed(ChangesetException $e, string $redirect): ?Response
    {
        $messages = [];
        foreach ($e->errors as $field => $errors) {
            if ($field === 'checks') {
                continue;
            }
            foreach ((array)$errors as $error) {
                $messages[] = sprintf('%s: %s', $field, is_array($error) ? implode(', ', $error) : $error);
            }
        }
        $this->Flash->error($e->getMessage() . ($messages ? ' ' . implode(' ', $messages) : ''));

        return $this->redirect($redirect);
    }
}
