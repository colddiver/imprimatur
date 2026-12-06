<?php
/**
 * A landing page: no title block (the content opens with a hero, which carries the page's name),
 * but the breadcrumbs of a page that has a parent, in a slim bar above the hero. Then the
 * subpages.
 *
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $page
 * @var string $content
 * @var list<array{title: string, url: string}> $breadcrumbs
 */
?>
<?php if ($breadcrumbs) : ?>
<div class="landing-breadcrumb container">
<?= $this->element('breadcrumb', ['breadcrumbs' => $breadcrumbs, 'current' => $page->title, 'class' => 'mb-0']) ?>
</div>
<?php endif; ?>
<div class="content">
    <?= $content ?>
</div>
<?= $this->element('subpages') ?>
