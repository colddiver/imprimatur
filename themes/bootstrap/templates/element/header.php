<?php
/**
 * Site header: the deep-ocean bar with the site name and the main menu. The menu button and
 * dropdowns are run by js/theme.js, so pages without tabs or accordions don't load Bootstrap's JS.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $site
 * @var array<string, list<array<string, mixed>>> $menus
 * @var string $homeUrl
 * @var list<array{language: string, name: string, url: string, current: bool}> $translations This page in the site's languages.
 */
?>
<header class="site-header" data-bs-theme="dark">
    <nav class="navbar navbar-expand-lg" aria-label="<?= h(__d('bootstrap_theme', 'Main')) ?>">
        <div class="container">
            <a class="navbar-brand site-brand" href="<?= h($homeUrl) ?>"><?= h($site['site_name']) ?></a>
<?php if ($translations !== []) : ?>
            <ul class="language-menu list-unstyled">
<?php foreach ($translations as $version) : ?>
<?php if (!$version['current']) : ?>
                <li><a class="nav-link" href="<?= h($version['url']) ?>" lang="<?= h($version['language']) ?>" hreflang="<?= h($version['language']) ?>"><?= h($version['name']) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
            </ul>
<?php endif; ?>
<?php if (!empty($menus['main'])) : ?>
            <button class="navbar-toggler" type="button" data-nav-toggle="main-menu"
                aria-controls="main-menu" aria-expanded="false" aria-label="<?= h(__d('bootstrap_theme', 'Open the menu')) ?>">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="main-menu">
                <ul class="navbar-nav ms-auto">
<?php foreach ($menus['main'] as $item) : ?>
<?php if ($item['children']) : ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle<?= $item['active'] ? ' active' : '' ?>" href="<?= h($item['url']) ?>"
                            role="button" data-nav-dropdown aria-expanded="false"><?= h($item['label']) ?></a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item<?= $item['current'] ? ' active' : '' ?>" href="<?= h($item['url']) ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?>><?= h($item['label']) ?></a></li>
                            <li><hr class="dropdown-divider"></li>
<?php foreach ($item['children'] as $child) : ?>
                            <li><a class="dropdown-item<?= $child['current'] ? ' active' : '' ?>" href="<?= h($child['url']) ?>"<?= $child['current'] ? ' aria-current="page"' : '' ?>><?= h($child['label']) ?></a></li>
<?php endforeach; ?>
                        </ul>
                    </li>
<?php else : ?>
                    <li class="nav-item">
                        <a class="nav-link<?= $item['active'] ? ' active' : '' ?>" href="<?= h($item['url']) ?>"<?= $item['current'] ? ' aria-current="page"' : '' ?>><?= h($item['label']) ?></a>
                    </li>
<?php endif; ?>
<?php endforeach; ?>
                </ul>
            </div>
<?php endif; ?>
        </div>
    </nav>
</header>
