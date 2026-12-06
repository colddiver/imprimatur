<?php
/**
 * The title block: breadcrumbs (under a parent page) and the page's title (not on the home page).
 *
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $page
 * @var list<array{title: string, url: string}> $breadcrumbs
 */
$showTitle = $page->slug !== 'home';
if (!$breadcrumbs && !$showTitle) {
    return;
}
?>
<div class="page-head">
<?php if ($breadcrumbs) : ?>
<?= $this->element('breadcrumb', ['breadcrumbs' => $breadcrumbs, 'current' => $page->title, 'class' => 'mb-2']) ?>
<?php endif; ?>
<?php if ($showTitle) : ?>
    <h1 class="page-title"><?= h($page->title) ?></h1>
<?php endif; ?>
</div>
