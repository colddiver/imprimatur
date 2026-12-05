<?php
/**
 * A page. Breadcrumbs, title, content and a list of subpages. The landing layout drops the
 * title block: its content usually starts with a hero.
 *
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $page
 * @var string $content
 * @var list<array{title: string, url: string}> $breadcrumbs
 * @var list<array{title: string, url: string, excerpt: string|null}> $subpages
 */
$landing = $this->getLayout() === 'landing';
$showTitle = $page->slug !== 'home';
?>
<?php if (!$landing && ($breadcrumbs || $showTitle)) : ?>
<div class="page-head">
<?php if ($breadcrumbs) : ?>
    <nav aria-label="Breadcrumb">
        <ol class="breadcrumb mb-2">
<?php foreach ($breadcrumbs as $crumb) : ?>
            <li class="breadcrumb-item"><a href="<?= h($crumb['url']) ?>"><?= h($crumb['title']) ?></a></li>
<?php endforeach; ?>
            <li class="breadcrumb-item active" aria-current="page"><?= h($page->title) ?></li>
        </ol>
    </nav>
<?php endif; ?>
<?php if ($showTitle) : ?>
    <h1 class="page-title"><?= h($page->title) ?></h1>
<?php endif; ?>
</div>
<?php endif; ?>
<div class="content">
    <?= $content ?>
</div>
<?php if ($subpages) : ?>
<section class="subpages mt-5" aria-label="In this section">
    <div class="row row-cols-1 row-cols-md-2 g-3">
<?php foreach ($subpages as $sub) : ?>
        <div class="col">
            <a class="card h-100 text-decoration-none subpage-card" href="<?= h($sub['url']) ?>">
                <div class="card-body">
                    <h2 class="h5 card-title"><?= h($sub['title']) ?></h2>
<?php if ($sub['excerpt']) : ?>
                    <p class="card-text text-body-secondary mb-0"><?= h($sub['excerpt']) ?></p>
<?php endif; ?>
                </div>
            </a>
        </div>
<?php endforeach; ?>
    </div>
</section>
<?php endif; ?>
