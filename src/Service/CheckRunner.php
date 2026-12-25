<?php
declare(strict_types=1);

namespace App\Service;

use App\Markdown\MarkdownRenderer;
use App\Markdown\MediaUrls;
use App\Markdown\NullComponentRenderer;
use App\Markdown\RenderContext;
use App\Site\Languages;
use App\Site\PagePatterns;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Datasource\FactoryLocator;
use Cake\ORM\Table;

/**
 * The checks run before publishing a changeset. Errors block Publish; warnings don't.
 * See docs/architecture.md, "Changesets".
 */
class CheckRunner
{
    /**
     * @param string|null $now UTC "YYYY-MM-DD HH:MM:SS" for the scheduled-post warnings; the
     *   current time by default (tests pass one).
     */
    public function __construct(
        private readonly SiteStateFactory $states = new SiteStateFactory(),
        private readonly MarkdownRenderer $markdown = new MarkdownRenderer(),
        private readonly ?string $now = null,
    ) {
    }

    /**
     * @return list<array{level: string, subject: string, message: string}>
     */
    public function run(int $changesetId): array
    {
        $results = [];
        $add = function (string $level, string $subject, string $message) use (&$results): void {
            $results[] = ['level' => $level, 'subject' => $subject, 'message' => $message];
        };

        $items = $this->table('ChangesetItems')->find()->where(['changeset_id' => $changesetId])->all()->toList();
        if ($items === []) {
            $add('error', 'Changeset', 'There is nothing to publish.');

            return $results;
        }

        $state = $this->states->forChangeset($changesetId);
        $live = $this->states->published();
        $theme = ThemeRegistry::active();

        foreach ($items as $item) {
            $payload = (array)$item->get('payload');
            $target = (int)$item->get('target_id');
            switch ($item->get('kind')) {
                case 'revision':
                    $node = $this->table('Nodes')->find()->where(['id' => $target])->first();
                    $current = $node?->get('published_revision_id');
                    if ($node !== null && $payload['base_revision_id'] !== ($current === null ? null : (int)$current)) {
                        $add(
                            'error',
                            $this->pageLabel($state, $target),
                            'Conflict: this page was published by another changeset since this one started. '
                                . 'Redo the change on the current version.',
                        );
                    }
                    $this->checkPage($state, $live, $target, $theme->layouts, $add);
                    break;
                case 'move':
                    $node = $this->table('Nodes')->find()->where(['id' => $target])->first();
                    $currentParent = $node?->get('parent_id');
                    if ($node !== null && $payload['base_parent_id'] !== ($currentParent === null ? null : (int)$currentParent)) {
                        $add(
                            'error',
                            $this->pageLabel($state, $target),
                            'Conflict: this page was moved by another changeset since this one started.',
                        );
                    }
                    if (!$state->isVisible($target) && $live->isVisible($target)) {
                        $add(
                            'warning',
                            $this->pageLabel($state, $target),
                            'After this move the page won\'t be visible (its new parent isn\'t).',
                        );
                    }
                    if ($live->isVisible($target) && $live->path($target) !== $state->path($target)) {
                        $add(
                            'warning',
                            $this->pageLabel($state, $target),
                            sprintf(
                                'Moves from %s to %s; a redirect will be created.',
                                $live->path($target),
                                $state->path($target) ?? '(hidden)',
                            ),
                        );
                    }
                    break;
                case 'delete':
                    $node = $this->table('Nodes')->find()->where(['id' => $target])->first();
                    $current = $node?->get('published_revision_id');
                    if ($node !== null && $payload['base_revision_id'] !== ($current === null ? null : (int)$current)) {
                        $add(
                            'error',
                            $this->pageLabel($live, $target),
                            'Conflict: this page was changed by another changeset since this one started.',
                        );
                    }
                    $hidden = count($live->visibleNodes($target));
                    if ($hidden > 0) {
                        $add(
                            'warning',
                            $this->pageLabel($live, $target),
                            sprintf('Removing this page also removes its %d subpage(s) from the site.', $hidden),
                        );
                    }
                    break;
                case 'menu':
                    $menu = $this->table('Menus')->find()->where(['id' => $target])->first();
                    $current = $menu?->get('published_revision_id');
                    if ($menu !== null && $payload['base_revision_id'] !== ($current === null ? null : (int)$current)) {
                        $add(
                            'error',
                            'Menu ' . $menu->get('name'),
                            'Conflict: this menu was published by another changeset since this one started.',
                        );
                    }
                    if ($menu !== null) {
                        $this->checkMenu($state, (string)$menu->get('name'), $state->menu((string)$menu->get('name')), $add);
                    }
                    break;
                case 'media':
                    $asset = $this->table('MediaAssets')->find()->where(['id' => $target])->first();
                    $current = $asset?->get('published_version_id');
                    if ($asset !== null && $payload['base_version_id'] !== ($current === null ? null : (int)$current)) {
                        $add(
                            'error',
                            'Media ' . $asset->get('name'),
                            'Conflict: this media file was replaced by another changeset since this one started.',
                        );
                    }
                    $versionId = $payload['version_id'] ?? null;
                    $version = $versionId === null ? null
                        : $this->table('MediaVersions')->find()->where(['id' => (int)$versionId])->first();
                    if ($asset !== null && $version !== null && $version->get('purged') !== null) {
                        $add(
                            'error',
                            'Media ' . $asset->get('name'),
                            'This version\'s file was deleted from the library. Upload the file again.',
                        );
                    }
                    break;
            }
        }

        // Two visible pages can't share a path.
        $seen = [];
        foreach ($state->visibleNodes() as $node) {
            $path = (string)$state->path($node->id);
            if (isset($seen[$path])) {
                $add(
                    'error',
                    $this->pageLabel($state, $node->id),
                    sprintf('Another page (%d) already uses %s. Change the slug.', $seen[$path], $path),
                );
            }
            $seen[$path] = $node->id;
        }

        // Each language has one version of a page, and its addresses to itself.
        $versions = [];
        $prefixes = array_map(Languages::slug(...), $state->languages->others());
        foreach ($state->visibleNodes() as $node) {
            $key = SiteState::translationGroup($node) . ' ' . $state->language($node);
            if (isset($versions[$key])) {
                $add('error', $this->pageLabel($state, $node->id), sprintf(
                    'Page %d already is this page in %s. Remove one of them.',
                    $versions[$key],
                    Languages::name($state->language($node)),
                ));
            }
            $versions[$key] = $node->id;
            if ($node->parentId === null && $node->language === null && in_array($node->slug, $prefixes, true)) {
                $add('error', $this->pageLabel($state, $node->id), sprintf(
                    'The address /%s/ belongs to the pages in that language. Change the slug.',
                    $node->slug,
                ));
            }
        }

        // Translations left behind by this changeset, or that it changes without catching up.
        $edited = [];
        foreach ($items as $item) {
            if ($item->get('kind') === 'revision') {
                $edited[(int)$item->get('target_id')] = true;
            }
        }
        foreach ((new TranslationStatus())->outdated($state) as $id => $changes) {
            $original = (int)$state->node($id)?->translationOf;
            if ($state->isVisible($id) && (isset($edited[$id]) || isset($edited[$original]))) {
                $add('warning', $this->pageLabel($state, $id), sprintf(
                    'Its original, %s, has changed since this translation (%s). Update it, then mark it as matching the original.',
                    $this->pageLabel($state, $original),
                    TranslationStatus::names($changes),
                ));
            }
        }

        return $results;
    }

    /**
     * @param list<array{level: string, subject: string, message: string}> $results
     */
    public static function hasErrors(array $results): bool
    {
        foreach ($results as $result) {
            if ($result['level'] === 'error') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<string> $layouts
     * @param callable(string, string, string): void $add
     */
    private function checkPage(SiteState $state, SiteState $live, int $nodeId, array $layouts, callable $add): void
    {
        $node = $state->node($nodeId);
        if ($node === null) {
            return;
        }
        $label = $this->pageLabel($state, $nodeId);

        if (!$state->isVisible($nodeId) && !$node->deleted) {
            $add('warning', $label, 'This page won\'t be visible: its parent page isn\'t on the site.');
        }

        $context = new RenderContext(
            $state,
            new NullComponentRenderer(),
            new MediaUrls(language: $node->language),
            nodeId: $nodeId,
        );
        $this->markdown->render($node->body, $context);
        foreach ($context->diagnostics->all() as $diagnostic) {
            $add($diagnostic['level'], $label, $diagnostic['message']);
        }

        foreach (PagePatterns::check($this->markdown->parse($node->body), $node->layout) as $problem) {
            $add('warning', $label, $problem);
        }
        if (preg_match_all('/\[TO CONFIRM:?([^\]]*)\]/i', $node->body, $m)) {
            foreach ($m[1] as $what) {
                $add('error', $label, 'Still to confirm: ' . (trim($what) !== '' ? trim($what) : '(no detail)'));
            }
        }
        $now = $this->now ?? gmdate('Y-m-d H:i:s');
        if ($node->isScheduledAfter($now) && !$node->deleted) {
            $add('warning', $label, sprintf(
                'Scheduled post: visitors see it from %s UTC. Until then the live site, its lists, feed and '
                    . 'sitemap leave it out%s.',
                $node->postDate,
                $live->asOf($now)->isVisible($nodeId) ? ', and it disappears from the live site when this is published' : '',
            ));
        }
        if (preg_match_all('/\bpage:(\d+)/', $node->body, $m)) {
            foreach (array_unique(array_map('intval', $m[1])) as $target) {
                $linked = $state->node($target);
                if ($target !== $nodeId && $linked !== null && $state->isVisible($target) && $linked->isScheduledAfter($now)) {
                    $add('warning', $label, sprintf(
                        'Links to %s, a post scheduled for %s UTC: on the live site the link leads nowhere until then.',
                        $this->pageLabel($state, $target),
                        $linked->postDate,
                    ));
                }
            }
        }
        if ($node->metaDescription === null || trim($node->metaDescription) === '') {
            $add('warning', $label, 'No meta description (used by search engines and link previews).');
        }
        if (!in_array($node->layout, $layouts, true)) {
            $add('warning', $label, sprintf('The theme has no "%s" layout; "default" will be used.', $node->layout));
        }
        $livePath = $live->path($nodeId);
        $newPath = $state->path($nodeId);
        if ($livePath !== null && $newPath !== null && $livePath !== $newPath) {
            $add('warning', $label, sprintf('The address changes from %s to %s; a redirect will be created.', $livePath, $newPath));
        }
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param callable(string, string, string): void $add
     */
    private function checkMenu(SiteState $state, string $name, array $entries, callable $add): void
    {
        foreach ($entries as $entry) {
            $target = isset($entry['node_id']) ? $state->node((int)$entry['node_id']) : null;
            $now = $this->now ?? gmdate('Y-m-d H:i:s');
            if ($target !== null && $state->isVisible($target->id) && $target->isScheduledAfter($now)) {
                $add(
                    'warning',
                    'Menu ' . $name,
                    sprintf(
                        'Entry "%s" points to a post scheduled for %s UTC; the live site hides the entry until then.',
                        $entry['label'] ?? '',
                        $target->postDate,
                    ),
                );
            }
            if (isset($entry['node_id']) && !$state->isVisible((int)$entry['node_id'])) {
                $add(
                    'warning',
                    'Menu ' . $name,
                    sprintf(
                        'Entry "%s" points to page %d, which won\'t be visible; it will be hidden.',
                        $entry['label'] ?? '',
                        $entry['node_id'],
                    ),
                );
            }
            $this->checkMenu($state, $name, array_values((array)($entry['children'] ?? [])), $add);
        }
    }

    private function pageLabel(SiteState $state, int $nodeId): string
    {
        $node = $state->node($nodeId);

        return $node !== null && $node->title !== '' ? sprintf('Page "%s" (%d)', $node->title, $nodeId) : sprintf('Page %d', $nodeId);
    }

    private function table(string $alias): Table
    {
        /** @var \Cake\ORM\Table */
        return FactoryLocator::get('Table')->get($alias);
    }
}
