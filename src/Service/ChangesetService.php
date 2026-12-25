<?php
declare(strict_types=1);

namespace App\Service;

use App\Model\Entity\Changeset;
use App\Model\Entity\ChangesetItem;
use App\Site\Languages;
use App\Site\SiteNode;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\I18n\DateTime;
use Cake\ORM\Table;
use DateTimeImmutable;

/**
 * Everything that changes the site goes through a changeset: page content, the page tree,
 * menus, media and redirects. Nothing here touches the live site; PublishService does that.
 *
 * Each change is one item per target: editing the same page twice in a changeset replaces the
 * item's revision but keeps the base it started from, which is what conflict detection uses.
 */
class ChangesetService
{
    public const EDITABLE = ['open', 'in_review'];

    /**
     * Fields a page revision has, and their defaults for a new page.
     */
    private const PAGE_FIELDS = [
        'title' => '',
        'slug' => '',
        'body' => '',
        'excerpt' => null,
        'meta_description' => null,
        'layout' => 'default',
        'og_media_asset_id' => null,
        'post_date' => null,
        'tags' => [],
    ];

    public function __construct(private readonly SiteStateFactory $states = new SiteStateFactory())
    {
    }

    public function create(string $title, ?string $description, Author $author): Changeset
    {
        $table = $this->table('Changesets');
        /** @var \App\Model\Entity\Changeset $changeset */
        $changeset = $table->newEntity(
            ['title' => trim($title), 'description' => $description, 'state' => 'open'] + $author->fields(),
            ['accessibleFields' => ['*' => true]],
        );
        $this->saveOrThrow($table, $changeset, 'The changeset could not be created.');

        return $changeset;
    }

    public function get(int $id): Changeset
    {
        /** @var \App\Model\Entity\Changeset|null $changeset */
        $changeset = $this->table('Changesets')->find()
            ->contain(['ChangesetItems' => fn($q) => $q->orderBy(['ChangesetItems.id' => 'ASC'])])
            ->where(['Changesets.id' => $id])
            ->first();
        if ($changeset === null) {
            throw new ChangesetException(sprintf('Changeset %d doesn\'t exist.', $id));
        }

        return $changeset;
    }

    /**
     * Creates or edits a page in a changeset. For an existing page, fields left out keep their
     * current value (from this changeset if it already edits the page, else the live page).
     *
     * @param int|null $nodeId Null for a new page.
     * @param array<string, mixed> $data title, slug, body, excerpt, meta_description, layout,
     *   og_media_asset_id, post_date, tags; for a new page also type, parent_id, position, and
     *   language and translation_of (the page it translates). A translation starts with the
     *   layout, sharing image and post date of that page, and under the translation of its parent.
     *   When editing a translation, matches_original says it is up to date with the original as
     *   it is in this changeset; without it, a translation that was behind still is.
     * @return array{node_id: int, revision_id: int}
     */
    public function savePage(int $changesetId, ?int $nodeId, array $data, Author $author): array
    {
        $changeset = $this->editable($changesetId);

        return $this->table('Nodes')->getConnection()->transactional(function () use ($changeset, $nodeId, $data, $author) {
            $nodes = $this->table('Nodes');
            $item = null;

            if ($nodeId === null) {
                $place = $this->newPagePlace((int)$changeset->get('id'), $data);
                $data = $place['data'];
                $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? (int)$data['parent_id'] : null;
                if ($parentId !== null) {
                    $this->existingNode($parentId);
                }
                $type = (string)($data['type'] ?? 'page');
                $node = $nodes->newEntity([
                    'type' => $type,
                    'parent_id' => $parentId,
                    'language' => $place['language'],
                    'translation_of' => $place['translation_of'],
                    'position' => isset($data['position']) ? (int)$data['position'] : $this->nextPosition($parentId),
                ], ['accessibleFields' => ['*' => true]]);
                $this->saveOrThrow($nodes, $node, 'The page could not be created.');
                $nodeId = (int)$node->get('id');
                $current = self::PAGE_FIELDS;
                $base = null;
                $madeFrom = null;
            } else {
                $node = $this->existingNode($nodeId);
                $item = $this->findItem((int)$changeset->get('id'), 'revision', $nodeId);
                $currentRevisionId = $item !== null
                    ? (int)$item->get('payload')['revision_id']
                    : $node->get('published_revision_id');
                if ($currentRevisionId === null && array_diff(['title', 'slug'], array_keys($data)) !== []) {
                    throw new ChangesetException(sprintf(
                        'Page %d isn\'t on the live site yet: it only exists in another changeset. '
                            . 'Edit it there, or give its title and slug.',
                        $nodeId,
                    ));
                }
                $current = $currentRevisionId === null
                    ? self::PAGE_FIELDS
                    : $this->revisionFields((int)$currentRevisionId);
                $madeFrom = $currentRevisionId === null || !empty($data['matches_original'])
                    ? null
                    : $this->table('Revisions')->get((int)$currentRevisionId)->get('translated_revision_id');
                $base = $item !== null ? $item->get('payload')['base_revision_id'] : $node->get('published_revision_id');
            }

            $fields = array_intersect_key($data, self::PAGE_FIELDS) + $current;
            $fields['title'] = trim((string)$fields['title']);
            $fields['slug'] = trim((string)$fields['slug']);
            $fields['body'] = str_replace("\r\n", "\n", (string)$fields['body']);
            $fields['tags'] = array_values(array_filter(array_map('trim', array_map('strval', (array)$fields['tags']))));
            foreach (['excerpt', 'meta_description'] as $optional) {
                $fields[$optional] = $fields[$optional] === null || trim((string)$fields[$optional]) === ''
                    ? null
                    : trim((string)$fields[$optional]);
            }
            if ($fields['og_media_asset_id'] === '') {
                $fields['og_media_asset_id'] = null;
            }

            // A post always has a date: the one given, or the moment it was written.
            if ($fields['post_date'] === '' || ($fields['post_date'] === null && $node->get('type') === 'post')) {
                $fields['post_date'] = $node->get('type') === 'post' ? gmdate('Y-m-d H:i:s') : null;
            } elseif ($fields['post_date'] !== null && !is_object($fields['post_date'])) {
                $date = str_replace('T', ' ', trim((string)$fields['post_date']));
                $date .= preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}$/', $date) ? ':00' : '';
                $parsed = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $date);
                if ($parsed === false || $parsed->format('Y-m-d H:i:s') !== $date) {
                    throw new ChangesetException(sprintf(
                        'The post date "%s" isn\'t a date and time like 2026-12-06 09:30:00 (UTC).',
                        (string)$fields['post_date'],
                    ));
                }
                $fields['post_date'] = $date;
            }
            // The original's revision a translation was made from (TranslationStatus).
            if ($node->get('translation_of') !== null) {
                $madeFrom ??= $this->states->forChangeset((int)$changeset->get('id'))
                    ->node((int)$node->get('translation_of'))?->revisionId;
            }
            $revisions = $this->table('Revisions');
            $revision = $revisions->newEntity(
                $fields + ['node_id' => $nodeId, 'translated_revision_id' => $madeFrom] + $author->fields(),
                ['accessibleFields' => ['*' => true]],
            );
            $this->saveOrThrow($revisions, $revision, 'The page has errors.');

            $this->upsertItem($changeset, 'revision', $nodeId, [
                'revision_id' => (int)$revision->get('id'),
                'base_revision_id' => $base === null ? null : (int)$base,
            ], $item);

            return ['node_id' => $nodeId, 'revision_id' => (int)$revision->get('id')];
        });
    }

    /**
     * Where a new page goes and in which language, for savePage(): its language (null for the
     * main one), the page it translates, and its fields with those a translation starts from.
     *
     * @param array<string, mixed> $data
     * @return array{language: string|null, translation_of: int|null, data: array<string, mixed>}
     */
    private function newPagePlace(int $changesetId, array $data): array
    {
        $given = trim((string)($data['language'] ?? ''));
        $originalId = (int)($data['translation_of'] ?? 0);
        $parentId = (int)($data['parent_id'] ?? 0);
        $state = $this->states->forChangeset($changesetId);
        $languages = $state->languages;
        $language = $given === '' ? null : (Languages::normalize($given) ?? $given);
        if ($language !== null && !$languages->has($language)) {
            throw new ChangesetException(sprintf('The site isn\'t in "%s". Its languages: %s (Settings).', $given, $languages));
        }

        if ($originalId !== 0) {
            $original = $state->node($originalId);
            if ($original === null || !$original->hasContent()) {
                throw new ChangesetException(sprintf('Page %d, the one to translate, doesn\'t exist.', $originalId));
            }
            if ($language === null) {
                throw new ChangesetException('A translation needs its language.');
            }
            // A translation of a translation belongs with the page both come from.
            $originalId = SiteState::translationGroup($original);
            foreach ($state->allNodes() as $node) {
                if (SiteState::translationGroup($node) === $originalId && $node->hasContent() && $state->language($node) === $language) {
                    throw new ChangesetException(sprintf('Page %d already is this page in %s.', $node->id, Languages::name($language)));
                }
            }
            $data = $this->translationDefaults($state, $original, $language, $data);
            $parentId = (int)($data['parent_id'] ?? 0);
        }

        if ($parentId !== 0) {
            $parent = $state->node($parentId) ?? throw new ChangesetException(sprintf('Page %d doesn\'t exist.', $parentId));
            $language ??= $state->language($parent);
            if ($language !== $state->language($parent)) {
                throw new ChangesetException('A page can only be under a page in the same language.');
            }
        }

        return [
            'language' => $language === $languages->main() ? null : $language,
            'translation_of' => $originalId === 0 ? null : $originalId,
            'data' => $data,
        ];
    }

    /**
     * What a new translation takes from the page it translates, unless given.
     *
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function translationDefaults(SiteState $state, SiteNode $original, string $language, array $data): array
    {
        if (isset($data['type']) && $data['type'] !== $original->type) {
            throw new ChangesetException(sprintf('A translation of a %1$s is a %1$s.', $original->type));
        }
        if (!array_key_exists('parent_id', $data) && $original->parentId !== null) {
            $parentId = $state->inLanguage($original->parentId, $language);
            $parent = $state->node($parentId);
            if ($parent === null || $state->language($parent) !== $language) {
                throw new ChangesetException(sprintf(
                    'Translate its parent page (%d) into %s first, or give the parent_id of a page in that language.',
                    $original->parentId,
                    Languages::name($language),
                ));
            }
            $data['parent_id'] = $parentId;
        }

        return $data + [
            'type' => $original->type,
            'position' => $original->position,
            'layout' => $original->layout,
            'og_media_asset_id' => $original->ogMediaAssetId,
            'post_date' => $original->postDate,
        ] + ($original->parentId === null && $original->slug === SiteState::HOME_SLUG ? ['slug' => SiteState::HOME_SLUG] : []);
    }

    /**
     * Moves a page under another parent (null for the top level) at a position.
     */
    public function move(int $changesetId, int $nodeId, ?int $parentId, int $position): void
    {
        $changeset = $this->editable($changesetId);
        $node = $this->existingNode($nodeId);
        if ($parentId !== null) {
            $parent = $this->existingNode($parentId);
            $state = $this->states->forChangeset($changesetId);
            $main = $state->languages->main();
            if (($parent->get('language') ?? $main) !== ($node->get('language') ?? $main)) {
                throw new ChangesetException('A page can only be under a page in the same language.');
            }
            for ($id = $parentId, $guard = 0; $id !== null && $guard < 100; $guard++) {
                if ($id === $nodeId) {
                    throw new ChangesetException('A page can\'t be moved under itself or one of its subpages.');
                }
                $id = $state->node($id)?->parentId;
            }
        }

        $item = $this->findItem((int)$changeset->get('id'), 'move', $nodeId);
        // Back where it is live: nothing to publish, so no change.
        $liveParent = $node->get('parent_id') === null ? null : (int)$node->get('parent_id');
        if ($parentId === $liveParent && $position === (int)$node->get('position')) {
            if ($item !== null) {
                $this->table('ChangesetItems')->deleteOrFail($item);
                $this->touch((int)$changeset->get('id'));
            }

            return;
        }
        $base = $item !== null
            ? ['base_parent_id' => $item->get('payload')['base_parent_id'], 'base_position' => $item->get('payload')['base_position']]
            : ['base_parent_id' => $node->get('parent_id'), 'base_position' => (int)$node->get('position')];
        $this->upsertItem($changeset, 'move', $nodeId, ['parent_id' => $parentId, 'position' => $position] + $base, $item);
    }

    /**
     * Puts pages under one parent in the given order (drag and drop in the page tree). Pages
     * already in the right relative order keep their positions; only the others get a move,
     * so the changeset shows what really changed.
     *
     * @param list<int> $nodeIds Every page under the parent, in the new order.
     */
    public function arrange(int $changesetId, ?int $parentId, array $nodeIds): void
    {
        $state = $this->states->forChangeset($changesetId);
        $nodeIds = array_values(array_unique(array_map('intval', $nodeIds)));
        $current = [];
        $live = [];
        foreach ($nodeIds as $id) {
            $node = $state->node($id) ?? throw new ChangesetException(sprintf('There is no page %d.', $id));
            $current[$id] = $node->parentId === $parentId ? $node->position : null;
            $published = $this->existingNode($id);
            $publishedParent = $published->get('parent_id') === null ? null : (int)$published->get('parent_id');
            if ($publishedParent === $parentId) {
                $live[$id] = (int)$published->get('position');
            }
        }

        foreach (self::positions($nodeIds, $current, $live) as $id => $position) {
            if ($current[$id] !== $position) {
                $this->move($changesetId, $id, $parentId, $position);
            }
        }
    }

    /**
     * New positions for an order: the longest run of pages whose current positions already
     * increase keeps them; the others are fitted into the gaps, or everything is renumbered
     * when a gap is too small.
     *
     * @param list<int> $order
     * @param array<int, int|null> $current Current position under this parent, null if elsewhere.
     * @param array<int, int> $live Live positions of pages live under this parent: used when
     *   they fit, so a page dragged back where it was leaves nothing to publish.
     * @return array<int, int>
     */
    public static function positions(array $order, array $current, array $live = []): array
    {
        // Longest increasing subsequence of the current positions (O(n²); a parent has few pages).
        $n = count($order);
        $length = array_fill(0, $n, 0);
        $previous = array_fill(0, $n, -1);
        $best = -1;
        for ($i = 0; $i < $n; $i++) {
            $pi = $current[$order[$i]];
            if ($pi === null) {
                continue;
            }
            $length[$i] = 1;
            for ($j = 0; $j < $i; $j++) {
                $pj = $current[$order[$j]];
                if ($pj !== null && $pj < $pi && $length[$j] + 1 > $length[$i]) {
                    $length[$i] = $length[$j] + 1;
                    $previous[$i] = $j;
                }
            }
            if ($best === -1 || $length[$i] > $length[$best]) {
                $best = $i;
            }
        }
        $kept = [];
        for ($i = $best; $i !== -1; $i = $previous[$i]) {
            $kept[$i] = true;
        }

        $out = [];
        $i = 0;
        while ($i < $n) {
            if (isset($kept[$i])) {
                $out[$order[$i]] = (int)$current[$order[$i]];
                $i++;
                continue;
            }
            // A run of pages to place, between the kept neighbours.
            $start = $i;
            while ($i < $n && !isset($kept[$i])) {
                $i++;
            }
            $count = $i - $start;
            $low = $start > 0 ? $out[$order[$start - 1]] : null;
            $high = $i < $n ? (int)$current[$order[$i]] : null;
            if ($low === null && $high === null) {
                $low = 0;
            }
            if ($low === null) {
                $low = $high - ($count + 1) * 10;
            }
            $run = array_slice($order, $start, $count);
            $previous = $low;
            $fits = true;
            foreach ($run as $id) {
                if (!isset($live[$id]) || $live[$id] <= $previous || ($high !== null && $live[$id] >= $high)) {
                    $fits = false;
                    break;
                }
                $previous = $live[$id];
            }
            if ($fits) {
                foreach ($run as $id) {
                    $out[$id] = $live[$id];
                }
                continue;
            }
            $step = $high === null ? 10 : intdiv($high - $low, $count + 1);
            if ($step < 1) {
                $renumbered = [];
                foreach ($order as $index => $id) {
                    $renumbered[$id] = ($index + 1) * 10;
                }

                return $renumbered;
            }
            for ($k = 0; $k < $count; $k++) {
                $out[$order[$start + $k]] = $low + $step * ($k + 1);
            }
        }

        return $out;
    }

    /**
     * Proposes removing a page (and with it, its subpages from the site).
     */
    public function deletePage(int $changesetId, int $nodeId): void
    {
        $changeset = $this->editable($changesetId);
        $node = $this->existingNode($nodeId);
        $item = $this->findItem((int)$changeset->get('id'), 'delete', $nodeId);
        $this->upsertItem($changeset, 'delete', $nodeId, [
            'base_revision_id' => $node->get('published_revision_id'),
        ], $item);
    }

    /**
     * Replaces a menu's entries.
     *
     * @param list<array<string, mixed>> $entries [{label, node_id | url, children: [...]}], two levels below the top at most.
     */
    public function setMenu(int $changesetId, string $name, array $entries, Author $author): void
    {
        $changeset = $this->editable($changesetId);
        $clean = $this->cleanMenuEntries($entries, 0);

        $this->table('Menus')->getConnection()->transactional(function () use ($changeset, $name, $clean, $author): void {
            $menus = $this->table('Menus');
            $menu = $menus->find()->where(['name' => $name])->first();
            if ($menu === null) {
                $menu = $menus->newEntity(['name' => $name], ['accessibleFields' => ['*' => true]]);
                $this->saveOrThrow($menus, $menu, 'Invalid menu name.');
            }
            $menuRevisions = $this->table('MenuRevisions');
            $revision = $menuRevisions->newEntity(
                ['menu_id' => $menu->get('id'), 'items' => $clean] + $author->fields(),
                ['accessibleFields' => ['*' => true]],
            );
            $this->saveOrThrow($menuRevisions, $revision, 'The menu could not be saved.');

            $item = $this->findItem((int)$changeset->get('id'), 'menu', (int)$menu->get('id'));
            $base = $item !== null ? $item->get('payload')['base_revision_id'] : $menu->get('published_revision_id');
            $this->upsertItem($changeset, 'menu', (int)$menu->get('id'), [
                'menu_revision_id' => (int)$revision->get('id'),
                'base_revision_id' => $base === null ? null : (int)$base,
            ], $item);
        });
    }

    /**
     * Records a media version as part of the changeset (MediaService calls this).
     */
    public function addMediaVersion(int $changesetId, int $assetId, int $versionId, ?int $baseVersionId): void
    {
        $changeset = $this->editable($changesetId);
        $item = $this->findItem((int)$changeset->get('id'), 'media', $assetId);
        $base = $item !== null ? $item->get('payload')['base_version_id'] : $baseVersionId;
        $this->upsertItem($changeset, 'media', $assetId, [
            'version_id' => $versionId,
            'base_version_id' => $base === null ? null : (int)$base,
        ], $item);
    }

    /**
     * Adds a 301 redirect, created on publish.
     */
    public function addRedirect(int $changesetId, string $fromPath, ?int $nodeId, ?string $url): void
    {
        $changeset = $this->editable($changesetId);
        $fromPath = '/' . ltrim(trim($fromPath), '/');
        if (strlen($fromPath) > 500 || !preg_match('~^/[^\s?#]*$~', $fromPath)) {
            throw new ChangesetException('A redirect starts at a path such as /old-page/.');
        }
        if ($nodeId === null && ($url === null || !preg_match('#^https?://#i', $url))) {
            throw new ChangesetException('A redirect goes to a page or an http(s) URL.');
        }
        $this->upsertItem($changeset, 'redirect', null, [
            'from_path' => $fromPath,
            'node_id' => $nodeId,
            'to_url' => $nodeId === null ? $url : null,
        ], null);
    }

    /**
     * Records an item with an exact payload, replacing the changeset's item for the same
     * target. For services that compute payloads themselves (revert, import).
     *
     * @param array<string, mixed> $payload
     */
    public function putItem(int $changesetId, string $kind, ?int $targetId, array $payload): void
    {
        $changeset = $this->editable($changesetId);
        $item = $targetId === null ? null : $this->findItem($changesetId, $kind, $targetId);
        $this->upsertItem($changeset, $kind, $targetId, $payload, $item);
    }

    /**
     * Drops one change from a changeset.
     */
    public function removeItem(int $changesetId, int $itemId): void
    {
        $this->editable($changesetId);
        $items = $this->table('ChangesetItems');
        $item = $items->find()->where(['id' => $itemId, 'changeset_id' => $changesetId])->first();
        if ($item === null) {
            throw new ChangesetException('That change isn\'t in this changeset.');
        }
        $items->deleteOrFail($item);
        $this->touch($changesetId);
    }

    /**
     * Settles a conflict: another changeset published the same page, menu or file after this
     * change started. `live` keeps what is live and drops this change; `mine` keeps this
     * change and starts it from the live version, so publishing it replaces that version.
     */
    public function resolveConflict(int $changesetId, int $itemId, string $choice): void
    {
        $this->editable($changesetId);
        if ($choice === 'live') {
            $this->removeItem($changesetId, $itemId);

            return;
        }
        if ($choice !== 'mine') {
            throw new ChangesetException('Choose "mine" or "live".');
        }
        $items = $this->table('ChangesetItems');
        $item = $items->find()->where(['id' => $itemId, 'changeset_id' => $changesetId])->first()
            ?? throw new ChangesetException('That change isn\'t in this changeset.');
        $target = (int)$item->get('target_id');
        $payload = (array)$item->get('payload');
        $nullableInt = fn(mixed $v): ?int => $v === null ? null : (int)$v;
        switch ($item->get('kind')) {
            case 'revision':
            case 'delete':
                $payload['base_revision_id'] = $nullableInt($this->table('Nodes')->get($target)->get('published_revision_id'));
                break;
            case 'move':
                $payload['base_parent_id'] = $nullableInt($this->table('Nodes')->get($target)->get('parent_id'));
                break;
            case 'menu':
                $payload['base_revision_id'] = $nullableInt($this->table('Menus')->get($target)->get('published_revision_id'));
                break;
            case 'media':
                $payload['base_version_id'] = $nullableInt($this->table('MediaAssets')->get($target)->get('published_version_id'));
                break;
            default:
                throw new ChangesetException('This change can\'t conflict.');
        }
        $item->set('payload', $payload);
        $items->saveOrFail($item);
        $this->touch($changesetId);
    }

    /**
     * Marks a changeset ready for review.
     */
    public function submit(int $changesetId): void
    {
        $changeset = $this->editable($changesetId);
        $changeset->set('state', 'in_review');
        $changeset->set('submitted', DateTime::now());
        $this->table('Changesets')->saveOrFail($changeset);
    }

    public function abandon(int $changesetId): void
    {
        $changeset = $this->editable($changesetId);
        $changeset->set('state', 'abandoned');
        $this->table('Changesets')->saveOrFail($changeset);
    }

    /**
     * Throws unless the changeset exists and can still be changed.
     */
    public function editable(int $changesetId): Changeset
    {
        /** @var \App\Model\Entity\Changeset|null $changeset */
        $changeset = $this->table('Changesets')->find()->where(['id' => $changesetId])->first();
        if ($changeset === null) {
            throw new ChangesetException(sprintf('Changeset %d doesn\'t exist.', $changesetId));
        }
        if (!in_array($changeset->get('state'), self::EDITABLE, true)) {
            throw new ChangesetException(sprintf('Changeset %d is %s and can\'t be changed.', $changesetId, $changeset->get('state')));
        }

        return $changeset;
    }

    /**
     * Current field values of a revision, in the shape savePage() takes.
     *
     * @return array<string, mixed>
     */
    public function revisionFields(int $revisionId): array
    {
        $revision = $this->table('Revisions')->get($revisionId);
        $fields = [];
        foreach (array_keys(self::PAGE_FIELDS) as $field) {
            $fields[$field] = $revision->get($field);
        }
        $fields['tags'] = (array)$fields['tags'];

        return $fields;
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array<string, mixed>>
     */
    private function cleanMenuEntries(array $entries, int $depth): array
    {
        if ($depth > 2) {
            throw new ChangesetException('Menus go at most two levels below the top.');
        }
        $clean = [];
        foreach ($entries as $entry) {
            if (!is_array($entry)) {
                throw new ChangesetException('Each menu entry is an object with a label and a node_id or url.');
            }
            $label = trim((string)($entry['label'] ?? ''));
            if (mb_strlen($label) > 100) {
                throw new ChangesetException('Menu labels are at most 100 characters.');
            }
            $out = ['label' => $label];
            if (isset($entry['node_id']) && $entry['node_id'] !== '') {
                $out['node_id'] = (int)$entry['node_id'];
                $this->existingNode($out['node_id']);
            } elseif (isset($entry['url']) && preg_match('#^https?://\S+$#i', (string)$entry['url'])) {
                if ($label === '') {
                    throw new ChangesetException('A menu entry with a URL needs a label.');
                }
                $out['url'] = (string)$entry['url'];
            } else {
                throw new ChangesetException(sprintf('Menu entry "%s" needs a node_id or an http(s) url.', $label));
            }
            $children = array_values((array)($entry['children'] ?? []));
            if ($children) {
                $out['children'] = $this->cleanMenuEntries($children, $depth + 1);
            }
            $clean[] = $out;
        }

        return $clean;
    }

    private function existingNode(int $nodeId): EntityInterface
    {
        $node = $this->table('Nodes')->find()->where(['id' => $nodeId, 'deleted IS' => null])->first();
        if ($node === null) {
            throw new ChangesetException(sprintf('Page %d doesn\'t exist.', $nodeId));
        }

        return $node;
    }

    private function nextPosition(?int $parentId): int
    {
        $query = $this->table('Nodes')->find();
        $query->select(['max' => $query->func()->max('position')])
            ->where($parentId === null ? ['parent_id IS' => null] : ['parent_id' => $parentId]);
        $max = $query->first()?->get('max');

        return ($max === null ? 0 : (int)$max) + 10;
    }

    private function findItem(int $changesetId, string $kind, ?int $targetId): ?ChangesetItem
    {
        /** @var \App\Model\Entity\ChangesetItem|null */
        return $this->table('ChangesetItems')->find()
            ->where(['changeset_id' => $changesetId, 'kind' => $kind, 'target_id' => $targetId])
            ->first();
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function upsertItem(Changeset $changeset, string $kind, ?int $targetId, array $payload, ?ChangesetItem $item): void
    {
        $items = $this->table('ChangesetItems');
        $item ??= $items->newEntity([
            'changeset_id' => $changeset->get('id'),
            'kind' => $kind,
            'target_id' => $targetId,
        ], ['accessibleFields' => ['*' => true]]);
        $item->set('payload', $payload);
        $this->saveOrThrow($items, $item, 'The change could not be recorded.');
        $this->touch((int)$changeset->get('id'));
    }

    private function touch(int $changesetId): void
    {
        $this->table('Changesets')->updateAll(['modified' => DateTime::now()], ['id' => $changesetId]);
    }

    private function saveOrThrow(Table $table, EntityInterface $entity, string $message): void
    {
        if (!$table->save($entity)) {
            throw new ChangesetException($message, $entity->getErrors());
        }
    }

    private function table(string $alias): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get($alias);
    }
}
