<?php
/**
 * A guide in chapters (the manual layout): beside the text, the guide's pages with this page's
 * sections under it; after the text, the previous and next pages. On a phone the contents fold
 * into a "Contents" panel above the text (folded by the script after it; without JavaScript it stays open).
 *
 * @var \App\View\AppView $this
 * @var \App\Site\SiteNode $page
 * @var string $content
 * @var list<array{level: int, id: string, text: string}> $toc
 * @var array{title: string, url: string, pages: list<array{title: string, url: string, depth: int, current: bool}>, previous: array{title: string, url: string}|null, next: array{title: string, url: string}|null}|null $guide
 */
$sections = array_values(array_filter($toc, fn(array $h): bool => $h['level'] === 2));
$hasMenu = $guide !== null || count($sections) > 1;
$onThisPage = function () use ($sections): string {
    if (count($sections) < 2) {
        return '';
    }
    $items = '';
    foreach ($sections as $section) {
        $items .= '<li><a href="#' . h($section['id']) . '">' . h($section['text']) . '</a></li>';
    }

    return '<ul class="manual-sections list-unstyled" aria-label="' . h(__d('bootstrap_theme', 'On this page')) . '">' . $items . '</ul>';
};
?>
<?= $this->element('page_head') ?>
<div class="manual row g-lg-5">
<?php if ($hasMenu) : ?>
    <aside class="col-lg-3 manual-aside">
        <details class="manual-menu" open>
            <summary><?= h(__d('bootstrap_theme', 'Contents')) ?></summary>
            <nav aria-label="<?= h($guide !== null ? $guide['title'] : __d('bootstrap_theme', 'On this page')) ?>">
<?php if ($guide !== null) : ?>
                <ul class="manual-pages list-unstyled">
<?php foreach ($guide['pages'] as $entry) : ?>
                    <li class="manual-depth-<?= min(3, $entry['depth']) ?><?= $entry['current'] ? ' manual-current' : '' ?>">
                        <a href="<?= h($entry['url']) ?>"<?= $entry['current'] ? ' aria-current="page"' : '' ?>><?= h($entry['title']) ?></a>
<?php if ($entry['current']) : ?>
                        <?= $onThisPage() ?>
<?php endif; ?>
                    </li>
<?php endforeach; ?>
                </ul>
<?php else : ?>
                <?= $onThisPage() ?>
<?php endif; ?>
            </nav>
        </details>
        <script>
            // On a phone the contents start folded, before the page is first drawn. Open without JavaScript.
            if (window.matchMedia('(max-width: 991.98px)').matches) { document.currentScript.previousElementSibling.open = false; }
        </script>
    </aside>
<?php endif; ?>
    <div class="<?= $hasMenu ? 'col-lg-9' : 'col-12' ?> manual-body">
        <div class="content">
            <?= $content ?>
        </div>
<?php if ($guide !== null && ($guide['previous'] || $guide['next'])) : ?>
        <nav class="manual-pager" aria-label="<?= h(__d('bootstrap_theme', 'Previous and next pages')) ?>">
<?php if ($guide['previous']) : ?>
            <a class="manual-previous" href="<?= h($guide['previous']['url']) ?>" rel="prev"><span><?= h(__d('bootstrap_theme', 'Previous')) ?></span><?= h($guide['previous']['title']) ?></a>
<?php endif; ?>
<?php if ($guide['next']) : ?>
            <a class="manual-next" href="<?= h($guide['next']['url']) ?>" rel="next"><span><?= h(__d('bootstrap_theme', 'Next')) ?></span><?= h($guide['next']['title']) ?></a>
<?php endif; ?>
        </nav>
<?php endif; ?>
    </div>
</div>
