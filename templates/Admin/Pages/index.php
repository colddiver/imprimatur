<?php
/**
 * @var \App\View\AppView $this
 * @var list<array{node: \App\Site\SiteNode, children: list<mixed>}> $tree
 * @var array<int, list<string>> $changed
 * @var array<int, array<string, mixed>> $outdated Translations whose original has changed since.
 * @var \App\Site\SiteState $live
 * @var \App\Site\SiteState $state
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 */

use App\Site\Languages;

$this->assign('title', 'Pages');
$csrf = h($this->getRequest()->getAttribute('csrfToken'));
$now = gmdate('Y-m-d H:i:s');
$render = function (array $branch, ?int $parentId = null) use (&$render, $changed, $outdated, $live, $state, $csrf, $now): string {
    $html = '<ul class="tree-list" data-parent="' . ($parentId ?? '') . '">';
    foreach ($branch as $entry) {
        $node = $entry['node'];
        $badges = $node->language === null ? '' : ' <span class="badge text-bg-light border" title="' . h(Languages::name($node->language)) . '">' . h($node->language) . '</span>';
        if ($node->type === 'post') {
            $badges .= ' <span class="badge text-bg-info">post' . ($node->postDate !== null ? ' · ' . h(substr($node->postDate, 0, 10)) : '') . '</span>';
        }
        if ($node->isScheduledAfter($now)) {
            $badges .= ' <span class="badge text-bg-primary" title="Visitors see it from this date (UTC)">scheduled · ' . h(substr((string)$node->postDate, 0, 16)) . '</span>';
        }
        if (!$live->isVisible($node->id) && $state->isVisible($node->id)) {
            $badges .= ' <span class="badge text-bg-success">new</span>';
        }
        foreach ($changed[$node->id] ?? [] as $kind) {
            $badges .= ' <span class="badge text-bg-warning">' . h(['revision' => 'edited', 'move' => 'moved', 'delete' => 'removed'][$kind] ?? $kind) . '</span>';
        }
        if (isset($outdated[$node->id])) {
            $badges .= ' <span class="badge text-bg-warning" title="The page it translates has changed since">original changed</span>';
        }
        if (!$state->isVisible($node->id)) {
            $badges .= ' <span class="badge text-bg-secondary">not visible</span>';
        }
        $html .= sprintf(
            '<li data-id="%1$d"><div class="d-flex flex-wrap gap-2 align-items-center">'
            . '<span class="tree-handle" title="Drag to move" aria-hidden="true">⠿</span>'
            . '<a href="/admin/pages/%1$d" class="fw-semibold">%2$s</a>'
            . '<code class="small">%3$s</code>%4$s<span class="ms-auto d-flex gap-1">'
            . '<a class="btn btn-sm btn-outline-secondary" href="/admin/pages/add?parent=%1$d">Add subpage</a>'
            . '<a class="btn btn-sm btn-outline-secondary" href="/admin/pages/add?type=post&amp;parent=%1$d">Add post</a>'
            . '<a class="btn btn-sm btn-outline-secondary" href="/admin/pages/%1$d/move">Move</a>'
            . '<form method="post" action="/admin/pages/%1$d/delete" onsubmit="return confirm(\'Remove this page (and its subpages) from the site when the changeset is published?\')">'
            . '<input type="hidden" name="_csrfToken" value="%5$s"><button class="btn btn-sm btn-outline-danger">Remove</button></form>'
            . '</span></div>%6$s</li>',
            $node->id,
            h($node->title !== '' ? $node->title : '(untitled)'),
            h((string)($state->path($node->id) ?? $node->slug)),
            $badges,
            $csrf,
            $render($entry['children'], $node->id),
        );
    }

    return $html . '</ul>';
};
?>
<?php
$this->assign('subtitle', $currentChangeset ? 'As they will be after this changeset.' : 'As they are live.');
$this->start('actions');
?>
    <a class="btn btn-primary" href="/admin/pages/add"><i class="bi bi-plus-lg" aria-hidden="true"></i> New page</a>
<?php $this->end(); ?>
<?php if (!$tree) : ?>
<div class="callout callout-info">No pages yet. Create a page with the slug <code>home</code> at the top level: it becomes the home page.</div>
<?php else : ?>
<p class="small text-body-secondary">Drag a page by <span aria-hidden="true">⠿</span> to reorder it, or onto another page's list to make it a subpage. Moves go into the changeset. <span class="d-none" id="tree-status" role="status"></span></p>
<div class="card card-outline card-primary"><div class="card-body tree" id="page-tree" data-csrf="<?= $csrf ?>"><?= $render($tree) ?></div></div>
<?php $this->append('script'); ?>
    <script src="/js/admin/sortable.min.js" defer></script>
    <script src="/js/admin/tree.js" defer></script>
<?php $this->end(); ?>
<?php endif; ?>
