<?php
declare(strict_types=1);

namespace App\Service;

use App\Site\SiteState;
use App\Site\SiteStateFactory;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\ORM\Table;

/**
 * Publishes a changeset: applies all its items to the live site in one transaction, records
 * what it changed (for revert), creates redirects for pages whose address changed, then
 * rebuilds the page cache and the public media files.
 *
 * This is the only code that changes the live site.
 */
class PublishService
{
    public function __construct(
        private readonly ChangesetService $changesets = new ChangesetService(),
        private readonly CheckRunner $checks = new CheckRunner(),
        private readonly SiteStateFactory $states = new SiteStateFactory(),
        private readonly ?PageCacheService $pageCache = new PageCacheService(),
        private readonly ?MediaService $media = new MediaService(),
    ) {
    }

    /**
     * @param string|null $userId The person publishing (null for the system, in tests and imports).
     * @return int The publish id.
     * @throws \App\Service\ChangesetException When the changeset can't be published; `errors`
     *   then holds the failed checks.
     */
    public function publish(int $changesetId, ?string $userId): int
    {
        $changeset = $this->changesets->editable($changesetId);
        $refusal = self::refusal($changeset, $userId);
        if ($refusal !== null) {
            throw new ChangesetException($refusal);
        }
        $results = $this->checks->run($changesetId);
        if (CheckRunner::hasErrors($results)) {
            throw new ChangesetException('The changeset has errors. Fix them before publishing.', ['checks' => $results]);
        }

        $before = $this->states->published();
        $connection = $this->table('Nodes')->getConnection();

        $publishId = $connection->transactional(function () use ($changeset, $changesetId, $userId, $before): int {
            $items = $this->table('ChangesetItems')->find()->where(['changeset_id' => $changesetId])
                ->orderBy(['id' => 'ASC'])->all();
            $record = ['nodes' => [], 'menus' => [], 'media' => []];
            $publishedVersions = [];

            foreach ($items as $item) {
                $payload = (array)$item->get('payload');
                $target = (int)$item->get('target_id');
                switch ($item->get('kind')) {
                    case 'revision':
                        $this->setNode($target, ['published_revision_id' => (int)$payload['revision_id']], $record);
                        break;
                    case 'delete':
                        // Removing a page unpublishes it: the node and its history stay, so a
                        // revert can bring it back.
                        $this->setNode($target, ['published_revision_id' => null], $record);
                        break;
                    case 'move':
                        $this->setNode($target, [
                            'parent_id' => $payload['parent_id'] === null ? null : (int)$payload['parent_id'],
                            'position' => (int)$payload['position'],
                        ], $record);
                        break;
                    case 'menu':
                        $menus = $this->table('Menus');
                        $menu = $menus->get($target);
                        $record['menus'][$target] ??= $menu->get('published_revision_id');
                        $menu->set('published_revision_id', (int)$payload['menu_revision_id']);
                        $menus->saveOrFail($menu);
                        break;
                    case 'media':
                        $assets = $this->table('MediaAssets');
                        $asset = $assets->get($target);
                        $record['media'][$target] ??= $asset->get('published_version_id');
                        $version = $payload['version_id'] === null ? null : (int)$payload['version_id'];
                        $asset->set('published_version_id', $version);
                        $assets->saveOrFail($asset);
                        if ($version !== null) {
                            $publishedVersions[] = $version;
                        }
                        break;
                    case 'redirect':
                        $this->saveRedirect(
                            (string)$payload['from_path'],
                            $payload['node_id'] === null ? null : (int)$payload['node_id'],
                            $payload['to_url'] ?? null,
                        );
                        break;
                }
            }

            $this->redirectMovedPages($before, $this->states->published());

            $publishes = $this->table('Publishes');
            $publish = $publishes->newEntity([
                'changeset_id' => $changesetId,
                'user_id' => $userId,
                'before_state' => $record + ['media_versions' => $publishedVersions],
            ], ['accessibleFields' => ['*' => true]]);
            $publishes->saveOrFail($publish);

            $changeset->set('state', 'published');
            $changeset->set('published', DateTime::now());
            $changeset->set('published_by', $userId);
            $this->table('Changesets')->saveOrFail($changeset);

            return (int)$publish->get('id');
        });

        $after = $this->states->published();
        $this->media?->publishFiles($after);
        $this->pageCache?->rebuild($after);

        return $publishId;
    }

    /**
     * Why this person may not publish this changeset, or null when they may. The role check
     * (Publisher or Admin) is in config/permissions.php; this is the rule from Settings that a
     * person's own changeset must be published by someone else.
     */
    public static function refusal(EntityInterface $changeset, ?string $userId): ?string
    {
        if (
            $userId !== null
            && (new SettingsService())->get('publish_by_other') === '1'
            && $changeset->get('author_kind') === 'user'
            && (string)$changeset->get('author_id') === $userId
        ) {
            return 'This is your own changeset: someone else has to publish it (Settings).';
        }

        return null;
    }

    /**
     * Creates a changeset that restores what a publish changed. It is published like any other.
     *
     * @return int The new changeset's id.
     */
    public function revert(int $publishId, Author $author): int
    {
        $publish = $this->table('Publishes')->get($publishId);
        $original = $this->table('Changesets')->get((int)$publish->get('changeset_id'));
        $before = (array)$publish->get('before_state');

        $changeset = $this->changesets->create(
            'Revert: ' . $original->get('title'),
            sprintf('Restores the site as it was before changeset %d was published.', $original->get('id')),
            $author,
        );
        $id = (int)$changeset->get('id');

        foreach ((array)($before['nodes'] ?? []) as $nodeId => $fields) {
            $node = $this->table('Nodes')->get((int)$nodeId);
            $fields = (array)$fields;
            if (array_key_exists('published_revision_id', $fields)) {
                $current = $node->get('published_revision_id');
                if ($fields['published_revision_id'] === null) {
                    $this->changesets->putItem($id, 'delete', (int)$nodeId, ['base_revision_id' => $current]);
                } else {
                    $this->changesets->putItem($id, 'revision', (int)$nodeId, [
                        'revision_id' => (int)$fields['published_revision_id'],
                        'base_revision_id' => $current === null ? null : (int)$current,
                    ]);
                }
            }
            if (array_key_exists('parent_id', $fields)) {
                $this->changesets->putItem($id, 'move', (int)$nodeId, [
                    'parent_id' => $fields['parent_id'],
                    'position' => (int)$fields['position'],
                    'base_parent_id' => $node->get('parent_id'),
                    'base_position' => (int)$node->get('position'),
                ]);
            }
        }
        foreach ((array)($before['menus'] ?? []) as $menuId => $revisionId) {
            $menu = $this->table('Menus')->get((int)$menuId);
            if ($revisionId === null) {
                $revisions = $this->table('MenuRevisions');
                $empty = $revisions->newEntity(
                    ['menu_id' => $menuId, 'items' => []] + $author->fields(),
                    ['accessibleFields' => ['*' => true]],
                );
                $revisions->saveOrFail($empty);
                $revisionId = $empty->get('id');
            }
            $this->changesets->putItem($id, 'menu', (int)$menuId, [
                'menu_revision_id' => (int)$revisionId,
                'base_revision_id' => $menu->get('published_revision_id'),
            ]);
        }
        foreach ((array)($before['media'] ?? []) as $assetId => $versionId) {
            $asset = $this->table('MediaAssets')->get((int)$assetId);
            $this->changesets->putItem($id, 'media', (int)$assetId, [
                'version_id' => $versionId === null ? null : (int)$versionId,
                'base_version_id' => $asset->get('published_version_id'),
            ]);
        }

        return $id;
    }

    /**
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $record
     */
    private function setNode(int $nodeId, array $fields, array &$record): void
    {
        $nodes = $this->table('Nodes');
        $node = $nodes->get($nodeId);
        foreach ($fields as $field => $value) {
            if (!array_key_exists($field, $record['nodes'][$nodeId] ?? [])) {
                $record['nodes'][$nodeId][$field] = $node->get($field);
                if ($field === 'parent_id') {
                    $record['nodes'][$nodeId]['position'] = (int)$node->get('position');
                }
            }
            $node->set($field, $value);
        }
        $nodes->saveOrFail($node);
    }

    /**
     * Every page that was live before and still is, but at another address, gets a redirect
     * from its old address.
     */
    private function redirectMovedPages(SiteState $before, SiteState $after): void
    {
        foreach ($before->visibleNodes() as $node) {
            $old = $before->path($node->id);
            $new = $after->path($node->id);
            if ($old !== null && $new !== null && $old !== $new && $old !== '/') {
                $this->saveRedirect($old, $node->id, null);
            }
        }
    }

    private function saveRedirect(string $fromPath, ?int $nodeId, ?string $url): void
    {
        $redirects = $this->table('Redirects');
        $redirect = $redirects->find()->where(['from_path' => $fromPath])->first()
            ?? $redirects->newEntity(['from_path' => $fromPath], ['accessibleFields' => ['*' => true]]);
        $redirect->set('node_id', $nodeId);
        $redirect->set('to_url', $nodeId === null ? $url : null);
        $redirects->saveOrFail($redirect);
    }

    private function table(string $alias): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get($alias);
    }
}
