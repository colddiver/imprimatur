<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Network\ClientIp;
use App\Service\AuditService;
use App\Service\Author;
use App\Service\ChangesetException;
use App\Service\ChangesetService;
use Cake\Controller\Controller;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Closure;

/**
 * Base for the agent API: JSON in and out, the authenticated bot, its own changesets only.
 *
 * Errors a bot can act on (validation, closed changeset, conflict) come back as 422 with a
 * message and, where useful, field errors or the failed checks.
 */
abstract class ApiController extends Controller
{
    protected ?string $defaultTable = '';

    protected ChangesetService $changesets;

    public function initialize(): void
    {
        parent::initialize();
        $this->changesets = new ChangesetService();
    }

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    protected function bot(): EntityInterface
    {
        /** @var \Cake\Datasource\EntityInterface */
        return $this->request->getAttribute('bot');
    }

    protected function author(): Author
    {
        return Author::bot((int)$this->bot()->get('id'));
    }

    /**
     * @param list<mixed>|array<string, mixed> $body
     */
    protected function json(array $body, int $status = 200): Response
    {
        return $this->response
            ->withStatus($status)
            ->withType('application/json')
            ->withHeader('Cache-Control', 'no-store')
            ->withStringBody((string)json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
    }

    /**
     * Runs a write, records it in the audit log, and turns changeset errors into 422.
     *
     * @param \Closure(): array<string, mixed> $write
     */
    protected function write(string $action, ?int $changesetId, Closure $write, int $status = 200): Response
    {
        try {
            $result = $write();
        } catch (ChangesetException $e) {
            $body = ['error' => $e->getMessage()];
            if (isset($e->errors['checks'])) {
                $body['checks'] = $e->errors['checks'];
            } elseif ($e->errors !== []) {
                $body['fields'] = $e->errors;
            }

            return $this->json($body, 422);
        }
        /** @var list<string> $proxies */
        $proxies = (array)Configure::read('Imprimatur.trustedProxies', []);
        (new AuditService())->record($this->author(), $action, $changesetId, ['result' => $result], ClientIp::of($this->request, $proxies));

        return $this->json($result, $status);
    }

    /**
     * The changeset, if this bot created it. Other changesets don't exist as far as a bot knows.
     */
    protected function ownChangeset(string|int $id): EntityInterface
    {
        $changeset = $this->fetchTable('Changesets')->find()
            ->where(['id' => (int)$id, 'author_kind' => 'bot', 'author_id' => (string)$this->bot()->get('id')])
            ->first();

        return $changeset ?? throw new NotFoundException('No such changeset for this bot.');
    }

    protected function previewUrl(int $changesetId, string $path = '/'): string
    {
        return rtrim((string)Configure::read('Imprimatur.adminUrl'), '/') . '/admin/preview/' . $changesetId . $path;
    }

    protected function reviewUrl(int $changesetId): string
    {
        return rtrim((string)Configure::read('Imprimatur.adminUrl'), '/') . '/admin/changesets/' . $changesetId;
    }
}
