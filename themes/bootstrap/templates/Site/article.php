<?php
/**
 * A post (the article layout): breadcrumbs, the title, the date and tags, the text, then the
 * newer and older posts. On a page that isn't a post, the title block and the text.
 *
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $page
 * @var string $content
 * @var list<array{title: string, url: string}> $breadcrumbs
 * @var array{date: string|null, tags: list<string>, newer: array{title: string, url: string}|null, older: array{title: string, url: string}|null}|null $post
 */
?>
<article class="article">
    <header class="page-head article-head">
<?php if ($breadcrumbs) : ?>
<?= $this->element('breadcrumb', ['breadcrumbs' => $breadcrumbs, 'current' => $page->title, 'class' => 'mb-2']) ?>
<?php endif; ?>
        <h1 class="page-title"><?= h($page->title) ?></h1>
<?php if ($post !== null && ($post['date'] || $post['tags'])) : ?>
        <p class="article-meta">
            <?= $this->element('post_date', ['date' => $post['date']]) ?>
<?php foreach ($post['tags'] as $tag) : ?>
            <span class="post-tag"><?= h($tag) ?></span>
<?php endforeach; ?>
        </p>
<?php endif; ?>
    </header>
    <div class="content">
        <?= $content ?>
    </div>
<?php if ($post !== null && ($post['newer'] || $post['older'])) : ?>
    <nav class="article-pager" aria-label="<?= h(__d('bootstrap_theme', 'Newer and older posts')) ?>">
<?php if ($post['newer']) : ?>
        <a class="article-newer" href="<?= h($post['newer']['url']) ?>" rel="prev"><span><?= h(__d('bootstrap_theme', 'Newer')) ?></span><?= h($post['newer']['title']) ?></a>
<?php endif; ?>
<?php if ($post['older']) : ?>
        <a class="article-older" href="<?= h($post['older']['url']) ?>" rel="next"><span><?= h(__d('bootstrap_theme', 'Older')) ?></span><?= h($post['older']['title']) ?></a>
<?php endif; ?>
    </nav>
<?php endif; ?>
</article>
