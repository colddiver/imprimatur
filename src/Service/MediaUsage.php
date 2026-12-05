<?php
declare(strict_types=1);

namespace App\Service;

use App\Site\SiteState;
use App\Site\SiteStateFactory;
use Cake\Datasource\FactoryLocator;

/**
 * Where media assets are used: in the text of live pages (media:<name>), as a page's sharing
 * image, and in the drafts of changesets still being worked on. Feeds the library's "used on"
 * lists and its "unused" filter.
 */
class MediaUsage
{
    private const REFERENCE = '/media:([a-z0-9]+(?:-[a-z0-9]+)*)/';

    public function __construct(private readonly SiteStateFactory $states = new SiteStateFactory())
    {
    }

    /**
     * Live pages using each asset.
     *
     * @return array<string, list<array{id: int, title: string, path: string}>> By asset name.
     */
    public function live(?SiteState $state = null): array
    {
        $state ??= $this->states->published();
        $out = [];
        foreach ($state->visibleNodes() as $node) {
            $names = self::names($node->body);
            if ($node->ogMediaAssetId !== null) {
                $og = $state->mediaById($node->ogMediaAssetId);
                if ($og !== null) {
                    $names[] = $og->name;
                }
            }
            foreach (array_unique($names) as $name) {
                $out[$name][] = ['id' => $node->id, 'title' => $node->title, 'path' => (string)$state->path($node->id)];
            }
        }

        return $out;
    }

    /**
     * Open or in-review changesets whose new page versions use an asset.
     *
     * @return list<array{id: int, title: string}>
     */
    public function inOpenChangesets(string $name, ?int $assetId = null): array
    {
        $changesets = FactoryLocator::get('Table')->get('Changesets');
        $items = FactoryLocator::get('Table')->get('ChangesetItems')->find()
            ->where([
                'kind' => 'revision',
                'changeset_id IN' => $changesets->find()->select(['id'])->where(['state IN' => ['open', 'in_review']]),
            ])
            ->all();
        $revisions = FactoryLocator::get('Table')->get('Revisions');
        $ids = [];
        foreach ($items as $item) {
            $revision = $revisions->find()->select(['body', 'og_media_asset_id'])
                ->where(['id' => (int)((array)$item->get('payload'))['revision_id']])->first();
            if ($revision === null) {
                continue;
            }
            $uses = in_array($name, self::names((string)$revision->get('body')), true)
                || ($assetId !== null && (int)$revision->get('og_media_asset_id') === $assetId);
            if ($uses) {
                $ids[(int)$item->get('changeset_id')] = true;
            }
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach ($changesets->find()->where(['id IN' => array_keys($ids)])->orderBy(['id' => 'DESC'])->all() as $changeset) {
            $out[] = ['id' => (int)$changeset->get('id'), 'title' => (string)$changeset->get('title')];
        }

        return $out;
    }

    /**
     * Every asset that open or in-review changesets need: used in a page draft (text or sharing
     * image) or given a new version there. Deleting one would break that changeset.
     *
     * @return array<string, list<int>> Asset name => changeset ids.
     */
    public function openChangesetNeeds(): array
    {
        $locator = FactoryLocator::get('Table');
        $open = $locator->get('Changesets')->find()->select(['id'])->where(['state IN' => ['open', 'in_review']]);
        $items = $locator->get('ChangesetItems')->find()
            ->where(['kind IN' => ['revision', 'media'], 'changeset_id IN' => $open])
            ->all();
        $assetNames = $locator->get('MediaAssets')->find('list', valueField: 'name')->toArray();
        $revisions = $locator->get('Revisions');
        $out = [];
        foreach ($items as $item) {
            $changesetId = (int)$item->get('changeset_id');
            $names = [];
            if ($item->get('kind') === 'media') {
                $names[] = $assetNames[(int)$item->get('target_id')] ?? null;
            } else {
                $revision = $revisions->find()->select(['body', 'og_media_asset_id'])
                    ->where(['id' => (int)((array)$item->get('payload'))['revision_id']])->first();
                if ($revision !== null) {
                    $names = self::names((string)$revision->get('body'));
                    $og = $revision->get('og_media_asset_id');
                    $names[] = $og === null ? null : ($assetNames[(int)$og] ?? null);
                }
            }
            foreach (array_filter($names) as $name) {
                $out[(string)$name][$changesetId] = $changesetId;
            }
        }

        return array_map('array_values', $out);
    }

    /**
     * @return list<string>
     */
    private static function names(string $markdown): array
    {
        preg_match_all(self::REFERENCE, $markdown, $m);

        return array_values(array_unique($m[1]));
    }
}
