<?php
declare(strict_types=1);

namespace App\Service;

use App\Site\SiteStateFactory;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;

/**
 * Describes a changeset's items for people reviewing it: what each change is, and for page
 * text, a diff against the live version. Used by the admin and the agent API.
 */
class ChangesetReview
{
    public function __construct(private readonly SiteStateFactory $states = new SiteStateFactory())
    {
    }

    /**
     * @return list<array<string, mixed>> id, kind, summary, target_id, diff (pages, Markdown), rendered
     *   (pages, rendered blocks), fields (changed page fields), conflict (message, and for pages
     *   the diff of what the other changeset published)
     */
    public function items(int $changesetId): array
    {
        $state = $this->states->forChangeset($changesetId);
        $live = $this->states->published();
        $items = $this->table('ChangesetItems')->find()->where(['changeset_id' => $changesetId])
            ->orderBy(['id' => 'ASC'])->all();

        $out = [];
        foreach ($items as $item) {
            $payload = (array)$item->get('payload');
            $target = $item->get('target_id') === null ? null : (int)$item->get('target_id');
            $entry = [
                'id' => (int)$item->get('id'),
                'kind' => (string)$item->get('kind'),
                'target_id' => $target,
                'payload' => $payload,
            ];

            switch ($item->get('kind')) {
                case 'revision':
                    $node = $state->node((int)$target);
                    $old = $payload['base_revision_id'] === null ? null : $this->revision((int)$payload['base_revision_id']);
                    $new = $this->revision((int)$payload['revision_id']);
                    $entry['summary'] = $old === null
                        ? sprintf('New page "%s" at %s', $new['title'], $state->path((int)$target) ?? '(not visible)')
                        : sprintf('Edited page "%s"', $new['title']);
                    $entry['url'] = $state->path((int)$target);
                    $entry['diff'] = LineDiff::compact(LineDiff::lines((string)($old['body'] ?? ''), (string)$new['body']));
                    $entry['rendered'] = (new RenderedDiff())->diff(
                        $old === null ? null : (string)($old['body'] ?? ''),
                        $live,
                        (string)$new['body'],
                        $state,
                        $changesetId,
                    );
                    $current = $this->nodeField((int)$target, 'published_revision_id');
                    if ($current !== null && self::differs($current, $payload['base_revision_id'])) {
                        $theirs = $this->revision($current);
                        $entry['conflict'] = [
                            'message' => sprintf(
                                'Since this change started, another changeset published a new version of "%s". '
                                    . 'Its changes, which keeping this version would undo:',
                                $theirs['title'] ?? $new['title'],
                            ),
                            'diff' => LineDiff::compact(LineDiff::lines((string)($old['body'] ?? ''), (string)($theirs['body'] ?? ''))),
                        ];
                    }
                    $entry['fields'] = [];
                    foreach (['title', 'slug', 'meta_description', 'excerpt', 'layout'] as $field) {
                        if ($old === null || ($old[$field] ?? null) !== ($new[$field] ?? null)) {
                            $entry['fields'][$field] = ['old' => $old[$field] ?? null, 'new' => $new[$field] ?? null];
                        }
                    }
                    if ($old !== null && ($old['translated_revision_id'] ?? null) !== ($new['translated_revision_id'] ?? null)) {
                        $entry['fields']['translation'] = ['old' => null, 'new' => 'marked as matching the original'];
                    }
                    unset($node);
                    break;
                case 'move':
                    $moved = $state->node((int)$target);
                    if (self::differs($this->nodeField((int)$target, 'parent_id'), $payload['base_parent_id'])) {
                        $entry['conflict'] = ['message' => 'Since this move was made, another changeset moved this page.'];
                    }
                    $entry['summary'] = sprintf(
                        'Moved page "%s" from %s to %s',
                        $moved === null ? (string)$target : $moved->title,
                        $live->path((int)$target) ?? '(not live)',
                        $state->path((int)$target) ?? '(not visible)',
                    );
                    break;
                case 'delete':
                    $removed = $live->node((int)$target);
                    if (self::differs($this->nodeField((int)$target, 'published_revision_id'), $payload['base_revision_id'])) {
                        $entry['conflict'] = ['message' => 'Since this removal was proposed, another changeset changed this page.'];
                    }
                    $entry['summary'] = sprintf(
                        'Removes page "%s" (%s) from the site',
                        $removed === null ? (string)$target : $removed->title,
                        $live->path((int)$target) ?? '',
                    );
                    break;
                case 'menu':
                    $menu = $this->table('Menus')->find()->where(['id' => $target])->first();
                    $entry['summary'] = sprintf('Menu "%s" updated', $menu?->get('name') ?? $target);
                    if ($menu !== null && self::differs($menu->get('published_revision_id'), $payload['base_revision_id'])) {
                        $entry['conflict'] = [
                            'message' => 'Since this change started, another changeset published a new version of this menu.',
                        ];
                    }
                    $entry['menu'] = $menu === null ? [] : $state->menu((string)$menu->get('name'));
                    break;
                case 'media':
                    $asset = $this->table('MediaAssets')->find()->where(['id' => $target])->first();
                    $entry['summary'] = $payload['base_version_id'] === null
                        ? sprintf('New media "%s"', $asset?->get('name'))
                        : sprintf('New version of media "%s"', $asset?->get('name'));
                    if ($asset !== null && self::differs($asset->get('published_version_id'), $payload['base_version_id'])) {
                        $entry['conflict'] = [
                            'message' => 'Since this change started, another changeset published a new version of this file '
                                . '(shown in the middle).',
                            'live_version_id' => (int)$asset->get('published_version_id'),
                        ];
                    }
                    $entry['version_id'] = $payload['version_id'];
                    $entry['base_version_id'] = $payload['base_version_id'];
                    break;
                case 'redirect':
                    $entry['summary'] = sprintf(
                        'Redirect %s → %s',
                        $payload['from_path'],
                        $payload['node_id'] !== null
                            ? ($state->path((int)$payload['node_id']) ?? 'page ' . $payload['node_id'])
                            : $payload['to_url'],
                    );
                    break;
                default:
                    $entry['summary'] = (string)$item->get('kind');
            }
            $out[] = $entry;
        }

        return $out;
    }

    /**
     * Whether what is live now differs from what a change started from (ids, null for none).
     */
    private static function differs(mixed $current, mixed $base): bool
    {
        return ($current === null ? null : (int)$current) !== ($base === null ? null : (int)$base);
    }

    private function nodeField(int $nodeId, string $field): ?int
    {
        $value = $this->table('Nodes')->find()->where(['id' => $nodeId])->first()?->get($field);

        return $value === null ? null : (int)$value;
    }

    /**
     * @return array<string, mixed>
     */
    private function revision(int $id): array
    {
        $revision = $this->table('Revisions')->find()->where(['id' => $id])->first();

        return $revision === null ? [] : $revision->toArray();
    }

    private function table(string $alias): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get($alias);
    }
}
