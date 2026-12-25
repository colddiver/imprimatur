<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Import\WordPress\Importer;
use App\Import\WordPress\ImportFile;
use App\Notification\NotificationService;
use App\Service\ChangesetReview;
use App\Service\CheckRunner;
use App\Service\MediaService;
use App\Site\SiteStateFactory;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * An agent's changesets. A bot can create changesets and change what is in its own ones,
 * then mark them ready for review. Publishing is not part of the API.
 */
class ChangesetsController extends ApiController
{
    private const PAGE_FIELDS = [
        'title', 'slug', 'body', 'excerpt', 'meta_description', 'layout', 'tags', 'og_media_asset_id', 'post_date',
        'matches_original',
    ];

    private const MEDIA_FIELDS = ['alt', 'caption', 'focal_x', 'focal_y', 'translations'];

    /**
     * GET /api/changesets: this bot's changesets.
     */
    public function index(): Response
    {
        $rows = $this->fetchTable('Changesets')->find()
            ->where(['author_kind' => 'bot', 'author_id' => (string)$this->bot()->get('id')])
            ->orderBy(['id' => 'DESC'])
            ->limit(50)
            ->all();
        $out = [];
        foreach ($rows as $row) {
            $out[] = [
                'id' => (int)$row->get('id'),
                'title' => $row->get('title'),
                'state' => $row->get('state'),
                'modified' => $row->get('modified')?->format(DATE_ATOM),
            ];
        }

        return $this->json(['changesets' => $out]);
    }

    /**
     * POST /api/changesets {title, description}
     */
    public function add(): Response
    {
        $data = (array)$this->request->getData();

        return $this->write('changeset.create', null, function () use ($data): array {
            $changeset = $this->changesets->create(
                (string)($data['title'] ?? ''),
                isset($data['description']) ? (string)$data['description'] : null,
                $this->author(),
            );
            $id = (int)$changeset->get('id');

            return ['id' => $id, 'state' => 'open', 'preview_url' => $this->previewUrl($id), 'review_url' => $this->reviewUrl($id)];
        }, 201);
    }

    /**
     * GET /api/changesets/{id}: its changes, the checks, and links for a person.
     */
    public function view(string $id): Response
    {
        $changeset = $this->ownChangeset($id);

        return $this->json([
            'id' => (int)$changeset->get('id'),
            'title' => $changeset->get('title'),
            'description' => $changeset->get('description'),
            'state' => $changeset->get('state'),
            'items' => array_map(
                fn(array $item): array => array_intersect_key($item, array_flip(['id', 'kind', 'target_id', 'summary', 'url', 'fields'])),
                (new ChangesetReview())->items((int)$id),
            ),
            'checks' => in_array($changeset->get('state'), ['open', 'in_review'], true) ? (new CheckRunner())->run((int)$id) : [],
            'preview_url' => $this->previewUrl((int)$id),
            'review_url' => $this->reviewUrl((int)$id),
        ]);
    }

    /**
     * GET /api/changesets/{id}/nodes/{node}: a page as it is in this changeset.
     */
    public function node(string $id, string $node): Response
    {
        $this->ownChangeset($id);
        $state = (new SiteStateFactory())->forChangeset((int)$id);
        $page = $state->node((int)$node);
        if ($page === null || !$page->hasContent()) {
            throw new NotFoundException('No such page in this changeset.');
        }

        return $this->json(SiteController::nodeData($page, $state));
    }

    /**
     * PUT /api/changesets/{id}/nodes/{node}: edit a page; fields left out keep their value.
     */
    public function savePage(string $id, string $node): Response
    {
        $this->ownChangeset($id);
        $fields = array_intersect_key((array)$this->request->getData(), array_flip(self::PAGE_FIELDS));

        return $this->write('page.save', (int)$id, fn(): array => $this->pageResult(
            (int)$id,
            $this->changesets->savePage((int)$id, (int)$node, $fields, $this->author()),
        ));
    }

    /**
     * POST /api/changesets/{id}/nodes: a new page {title, slug, body, ..., parent_id, position, language, translation_of}.
     */
    public function addPage(string $id): Response
    {
        $this->ownChangeset($id);
        $data = (array)$this->request->getData();
        $place = ['type', 'parent_id', 'position', 'language', 'translation_of'];
        $fields = array_intersect_key($data, array_flip([...self::PAGE_FIELDS, ...$place]));

        return $this->write('page.create', (int)$id, fn(): array => $this->pageResult(
            (int)$id,
            $this->changesets->savePage((int)$id, null, $fields, $this->author()),
        ), 201);
    }

    /**
     * POST /api/changesets/{id}/moves {node_id, parent_id, position}
     */
    public function move(string $id): Response
    {
        $this->ownChangeset($id);
        $data = (array)$this->request->getData();

        return $this->write('page.move', (int)$id, function () use ($id, $data): array {
            $parent = $data['parent_id'] ?? null;
            $this->changesets->move(
                (int)$id,
                (int)($data['node_id'] ?? 0),
                $parent === null || $parent === '' ? null : (int)$parent,
                (int)($data['position'] ?? 0),
            );

            return ['ok' => true];
        });
    }

    /**
     * POST /api/changesets/{id}/deletes {node_id}
     */
    public function delete(string $id): Response
    {
        $this->ownChangeset($id);
        $nodeId = (int)$this->request->getData('node_id');

        return $this->write('page.delete', (int)$id, function () use ($id, $nodeId): array {
            $this->changesets->deletePage((int)$id, $nodeId);

            return ['ok' => true];
        });
    }

    /**
     * PUT /api/changesets/{id}/menus/{name} {entries: [{label, node_id | url, children}]}
     */
    public function menu(string $id, string $name): Response
    {
        $this->ownChangeset($id);
        $entries = array_values((array)$this->request->getData('entries'));

        return $this->write('menu.save', (int)$id, function () use ($id, $name, $entries): array {
            $this->changesets->setMenu((int)$id, $name, $entries, $this->author());

            return ['ok' => true];
        });
    }

    /**
     * POST /api/changesets/{id}/media (multipart: file, name, alt, caption, focal_x, focal_y, translations):
     * a new asset, or a new version of an existing one with the same name.
     */
    public function upload(string $id): Response
    {
        $this->ownChangeset($id);
        $file = $this->request->getData('file');
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            return $this->json(['error' => 'Send the file as multipart form data in "file" (25 MB at most).'], 422);
        }
        $tmp = (string)tempnam(TMP, 'api');
        $file->moveTo($tmp);
        $data = (array)$this->request->getData();
        // Multipart: a JSON object in one field, or translations[fr][alt].
        $translations = $data['translations'] ?? [];
        $translations = is_string($translations) ? json_decode($translations, true) : $translations;
        try {
            return $this->write('media.upload', (int)$id, fn(): array => (new MediaService())->upload(
                (int)$id,
                (string)($data['name'] ?? ''),
                $tmp,
                $file->getClientFilename(),
                [
                    'alt' => $data['alt'] ?? null,
                    'caption' => $data['caption'] ?? null,
                    'focal_x' => isset($data['focal_x']) ? (float)$data['focal_x'] : null,
                    'focal_y' => isset($data['focal_y']) ? (float)$data['focal_y'] : null,
                    'translations' => $translations,
                ],
                $this->author(),
            ), 201);
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    /**
     * PATCH /api/changesets/{id}/media/{name} {alt, caption, focal_x, focal_y, translations: {fr: {alt, caption}}}
     */
    public function mediaMeta(string $id, string $name): Response
    {
        $this->ownChangeset($id);
        $meta = array_intersect_key((array)$this->request->getData(), array_flip(self::MEDIA_FIELDS));

        return $this->write('media.meta', (int)$id, fn(): array => [
            'version_id' => (new MediaService())->updateMeta((int)$id, $name, $meta, $this->author()),
        ]);
    }

    /**
     * POST /api/changesets/{id}/redirects {from_path, node_id | url}
     */
    public function addRedirect(string $id): Response
    {
        $this->ownChangeset($id);
        $data = (array)$this->request->getData();

        return $this->write('redirect.add', (int)$id, function () use ($id, $data): array {
            $this->changesets->addRedirect(
                (int)$id,
                (string)($data['from_path'] ?? ''),
                isset($data['node_id']) ? (int)$data['node_id'] : null,
                isset($data['url']) ? (string)$data['url'] : null,
            );

            return ['ok' => true];
        });
    }

    /**
     * DELETE /api/changesets/{id}/items/{item}: drop one change.
     */
    public function removeItem(string $id, string $item): Response
    {
        $this->ownChangeset($id);

        return $this->write('item.remove', (int)$id, function () use ($id, $item): array {
            $this->changesets->removeItem((int)$id, (int)$item);

            return ['ok' => true];
        });
    }

    /**
     * GET /api/changesets/{id}/media/{name}/file: the file of a media asset as this changeset
     * uses it (its new version, else the live one), so an agent can look at an image.
     */
    public function mediaFile(string $id, string $name): Response
    {
        $this->ownChangeset($id);
        $media = (new SiteStateFactory())->forChangeset((int)$id)->media($name)
            ?? throw new NotFoundException('No such media in this changeset or on the site.');
        $path = (new MediaService())->storedPath($media->sha256, $media->extension);
        if (!is_file($path)) {
            throw new NotFoundException('The file is missing.');
        }

        return $this->response->withFile($path)->withType($media->mimeType)
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Content-Security-Policy', 'sandbox');
    }

    /**
     * POST /api/imports/wordpress (multipart: file, media_base): import a WordPress export
     * into a new changeset owned by this bot.
     */
    public function importWordpress(): Response
    {
        $file = $this->request->getData('file');
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            return $this->json(['error' => 'Send the WXR or JSON export as multipart form data in "file".'], 422);
        }
        $mediaBase = trim((string)$this->request->getData('media_base')) ?: null;
        set_time_limit(600);
        try {
            $data = ImportFile::read((string)$file->getStream());
        } catch (RuntimeException $e) {
            return $this->json(['error' => $e->getMessage()], 422);
        }

        return $this->write('wordpress.import', null, function () use ($data, $mediaBase): array {
            $result = (new Importer())->import($data, $this->author(), $mediaBase);

            return $result + [
                'preview_url' => $this->previewUrl($result['changeset_id']),
                'review_url' => $this->reviewUrl($result['changeset_id']),
            ];
        }, 201);
    }

    /**
     * POST /api/changesets/{id}/submit: ready for a person to review and publish.
     */
    public function submit(string $id): Response
    {
        $this->ownChangeset($id);

        return $this->write('changeset.submit', (int)$id, function () use ($id): array {
            $this->changesets->submit((int)$id);
            (new NotificationService())->changesetSubmitted((int)$id);
            $checks = (new CheckRunner())->run((int)$id);

            return [
                'state' => 'in_review',
                'errors' => count(array_filter($checks, fn($c) => $c['level'] === 'error')),
                'warnings' => count(array_filter($checks, fn($c) => $c['level'] === 'warning')),
                'review_url' => $this->reviewUrl((int)$id),
                'preview_url' => $this->previewUrl((int)$id),
            ];
        });
    }

    /**
     * @param array{node_id: int, revision_id: int} $result
     * @return array<string, mixed>
     */
    private function pageResult(int $changesetId, array $result): array
    {
        $path = (new SiteStateFactory())->forChangeset($changesetId)->path($result['node_id']);

        return $result + ['path' => $path, 'preview_url' => $path === null ? null : $this->previewUrl($changesetId, $path)];
    }
}
