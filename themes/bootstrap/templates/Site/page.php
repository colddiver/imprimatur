<?php
/**
 * A page (the default and wide layouts): the title block, the content, the subpages.
 *
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $page
 * @var string $content
 */
?>
<?= $this->element('page_head') ?>
<div class="content">
    <?= $content ?>
</div>
<?= $this->element('subpages') ?>
