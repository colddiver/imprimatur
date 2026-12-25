<?php
/**
 * Site footer: the same deep ocean as the header.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $site
 * @var array<string, list<array<string, mixed>>> $menus
 * @var string $homeUrl
 */
?>
<footer class="site-footer" data-bs-theme="dark">
    <div class="container">
        <div class="row g-4 align-items-start">
            <div class="col-md-6">
                <a class="site-brand d-inline-block mb-2" href="<?= h($homeUrl) ?>"><?= h($site['site_name']) ?></a>
<?php if ($site['site_tagline'] !== '') : ?>
                <p class="footer-tagline mb-0"><?= h($site['site_tagline']) ?></p>
<?php endif; ?>
            </div>
<?php if (!empty($menus['footer'])) : ?>
            <nav class="col-md-6" aria-label="<?= h(__d('bootstrap_theme', 'Footer')) ?>">
                <ul class="nav justify-content-md-end">
<?php foreach ($menus['footer'] as $item) : ?>
                    <li class="nav-item"><a class="nav-link" href="<?= h($item['url']) ?>"><?= h($item['label']) ?></a></li>
<?php endforeach; ?>
                </ul>
            </nav>
<?php endif; ?>
        </div>
        <p class="footer-legal mt-4 mb-0">
            <?= h($site['footer_text'] !== '' ? $site['footer_text'] : '© ' . date('Y') . ' ' . $site['site_name']) ?>
        </p>
    </div>
</footer>
