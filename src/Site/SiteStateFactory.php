<?php
declare(strict_types=1);

namespace App\Site;

use App\Model\Entity\MediaVersion;
use App\Model\Entity\Revision;
use App\Service\SettingsService;
use Cake\Datasource\EntityInterface;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;
use DateTimeInterface;

/**
 * Builds SiteState objects from the database: the published state, or the published state
 * with a changeset applied (its preview).
 */
class SiteStateFactory
{
    /**
     * Everything published, scheduled posts included: the admin's and the agents' view. What
     * visitors see is live().
     */
    public function published(): SiteState
    {
        [$nodes, $media, $menus] = $this->publishedParts();

        return new SiteState($nodes, $media, $menus, languages: (new SettingsService())->languages());
    }

    /**
     * What visitors see: the published state without the posts scheduled after $now (UTC,
     * "YYYY-MM-DD HH:MM:SS"; the current time by default).
     */
    public function live(?string $now = null): SiteState
    {
        return $this->published()->asOf($now ?? gmdate('Y-m-d H:i:s'));
    }

    /**
     * The site as it will be once the changeset is published.
     */
    public function forChangeset(int $changesetId): SiteState
    {
        [$nodes, $media, $menus] = $this->publishedParts();

        $items = $this->table('ChangesetItems')->find()
            ->where(['changeset_id' => $changesetId])
            ->orderBy(['id' => 'ASC'])
            ->all();

        // Revisions first, then moves and deletes, so a move of a new page finds the page.
        $revisionIds = [];
        $versionIds = [];
        $menuRevisionIds = [];
        foreach ($items as $item) {
            $payload = (array)$item->get('payload');
            match ($item->get('kind')) {
                'revision' => $revisionIds[(int)$item->get('target_id')] = (int)$payload['revision_id'],
                'media' => $versionIds[(int)$item->get('target_id')] = $payload['version_id'] === null ? null : (int)$payload['version_id'],
                'menu' => $menuRevisionIds[(int)$item->get('target_id')] = (int)$payload['menu_revision_id'],
                default => null,
            };
        }

        if ($revisionIds) {
            $revisions = $this->table('Revisions')->find()->where(['id IN' => array_values($revisionIds)])->all();
            $nodeRows = $this->table('Nodes')->find()
                ->where(['id IN' => array_keys($revisionIds), 'deleted IS' => null])
                ->all()
                ->indexBy('id')
                ->toArray();
            foreach ($revisions as $revision) {
                /** @var \App\Model\Entity\Revision $revision */
                $nodeId = (int)$revision->get('node_id');
                $row = $nodeRows[$nodeId] ?? null;
                if ($row === null) {
                    continue;
                }
                $nodes[$nodeId] = $this->siteNode($row, $revision);
            }
        }

        foreach ($items as $item) {
            $payload = (array)$item->get('payload');
            $id = (int)$item->get('target_id');
            if ($item->get('kind') === 'move' && isset($nodes[$id])) {
                $nodes[$id] = $nodes[$id]->with([
                    'parentId' => $payload['parent_id'] === null ? null : (int)$payload['parent_id'],
                    'position' => (int)$payload['position'],
                ]);
            } elseif ($item->get('kind') === 'delete' && isset($nodes[$id])) {
                $nodes[$id] = $nodes[$id]->with(['deleted' => true]);
            }
        }

        if ($versionIds) {
            $assets = $this->table('MediaAssets')->find()->where(['id IN' => array_keys($versionIds)])
                ->all()->indexBy('id')->toArray();
            // A null version takes the asset off the site (a reverted first upload).
            foreach ($versionIds as $assetId => $versionId) {
                if ($versionId === null && isset($assets[$assetId])) {
                    unset($media[(string)$assets[$assetId]->get('name')]);
                }
            }
            $versionIds = array_filter($versionIds, fn(?int $v): bool => $v !== null);
            $versions = $versionIds === [] ? [] : $this->table('MediaVersions')->find()
                ->where(['id IN' => array_values($versionIds)])->all();
            foreach ($versions as $version) {
                /** @var \App\Model\Entity\MediaVersion $version */
                $asset = $assets[(int)$version->get('media_asset_id')] ?? null;
                if ($asset !== null) {
                    $media[(string)$asset->get('name')] = $this->siteMedia((string)$asset->get('name'), $version, true);
                }
            }
        }

        if ($menuRevisionIds) {
            $menuNames = $this->table('Menus')->find('list', valueField: 'name')
                ->where(['id IN' => array_keys($menuRevisionIds)])->toArray();
            $menuRevisions = $this->table('MenuRevisions')->find()
                ->where(['id IN' => array_values($menuRevisionIds)])->all();
            foreach ($menuRevisions as $menuRevision) {
                $name = $menuNames[(int)$menuRevision->get('menu_id')] ?? null;
                if ($name !== null) {
                    $menus[(string)$name] = array_values((array)$menuRevision->get('items'));
                }
            }
        }

        return new SiteState($nodes, $media, $menus, $changesetId, languages: (new SettingsService())->languages());
    }

    /**
     * @return array{0: array<int, \App\Site\SiteNode>, 1: array<string, \App\Site\SiteMedia>, 2: array<string, list<array<string, mixed>>>}
     */
    private function publishedParts(): array
    {
        $nodes = [];
        $rows = $this->table('Nodes')->find()
            ->contain(['PublishedRevisions'])
            ->where(['Nodes.deleted IS' => null])
            ->all();
        foreach ($rows as $row) {
            $revision = $row->get('published_revision');
            $id = (int)$row->get('id');
            $parentId = $row->get('parent_id') === null ? null : (int)$row->get('parent_id');
            $nodes[$id] = $revision instanceof Revision
                ? $this->siteNode($row, $revision)
                : new SiteNode(
                    $id,
                    (string)$row->get('type'),
                    $parentId,
                    (int)$row->get('position'),
                    null,
                    '',
                    '',
                    '',
                    null,
                    null,
                    'default',
                    null,
                    null,
                    [],
                    false,
                    $row->get('language'),
                    $row->get('translation_of') === null ? null : (int)$row->get('translation_of'),
                );
        }

        $media = [];
        $assets = $this->table('MediaAssets')->find()
            ->contain(['PublishedVersions'])
            ->where(['MediaAssets.deleted IS' => null, 'MediaAssets.published_version_id IS NOT' => null])
            ->all();
        foreach ($assets as $asset) {
            $version = $asset->get('published_version');
            if ($version instanceof MediaVersion) {
                $media[(string)$asset->get('name')] = $this->siteMedia((string)$asset->get('name'), $version, false);
            }
        }

        $menus = [];
        $menuRows = $this->table('Menus')->find()->contain(['PublishedMenuRevisions'])->all();
        foreach ($menuRows as $menu) {
            $revision = $menu->get('published_menu_revision');
            $menus[(string)$menu->get('name')] = $revision === null ? [] : array_values((array)$revision->get('items'));
        }

        return [$nodes, $media, $menus];
    }

    private function siteNode(EntityInterface $row, Revision $revision): SiteNode
    {
        $postDate = $revision->get('post_date');

        return new SiteNode(
            (int)$row->get('id'),
            (string)$row->get('type'),
            $row->get('parent_id') === null ? null : (int)$row->get('parent_id'),
            (int)$row->get('position'),
            (int)$revision->get('id'),
            (string)$revision->get('title'),
            (string)$revision->get('slug'),
            (string)$revision->get('body'),
            $revision->get('excerpt') === null ? null : (string)$revision->get('excerpt'),
            $revision->get('meta_description') === null ? null : (string)$revision->get('meta_description'),
            (string)$revision->get('layout'),
            $revision->get('og_media_asset_id') === null ? null : (int)$revision->get('og_media_asset_id'),
            $postDate instanceof DateTimeInterface ? $postDate->format('Y-m-d H:i:s') : null,
            array_values(array_map('strval', (array)$revision->get('tags'))),
            false,
            $row->get('language'),
            $row->get('translation_of') === null ? null : (int)$row->get('translation_of'),
            $revision->get('translated_revision_id') === null ? null : (int)$revision->get('translated_revision_id'),
        );
    }

    private function siteMedia(string $name, MediaVersion $version, bool $draft): SiteMedia
    {
        return new SiteMedia(
            (int)$version->get('media_asset_id'),
            $name,
            (int)$version->get('id'),
            (string)$version->get('sha256'),
            (string)$version->get('extension'),
            (string)$version->get('mime_type'),
            $version->get('width') === null ? null : (int)$version->get('width'),
            $version->get('height') === null ? null : (int)$version->get('height'),
            $version->get('alt') === null ? null : (string)$version->get('alt'),
            $version->get('caption') === null ? null : (string)$version->get('caption'),
            (float)$version->get('focal_x'),
            (float)$version->get('focal_y'),
            $draft,
            $version->get('size') === null ? null : (int)$version->get('size'),
            (array)$version->get('translations'),
        );
    }

    private function table(string $alias): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get($alias);
    }
}
