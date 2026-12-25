<?php
/**
 * The page's subpages as cards, after its content. Each card's text is the subpage's excerpt.
 *
 * @var \App\View\AppView $this
 * @var list<array{title: string, url: string, excerpt: string|null}> $subpages
 */
if (!$subpages) {
    return;
}
?>
<section class="subpages mt-5" aria-label="<?= h(__d('bootstrap_theme', 'In this section')) ?>">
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
