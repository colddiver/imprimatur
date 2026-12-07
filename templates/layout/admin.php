<?php
/**
 * Admin layout: AdminLTE 4 (Bootstrap 5.3), independent of the public theme. Signed in: a dark
 * sidebar grouped by subject, with badges for what needs attention, and a top bar with the
 * changeset one works in. Signed out (sign-in, verification, first admin): a centred card.
 *
 * A view sets its title (`$this->assign('title', …)`) and may fill these blocks:
 * - `heading`: the page's <h1> as HTML, when it isn't the title as text;
 * - `subtitle`: a line under the heading;
 * - `actions`: buttons on the right of the heading.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed>|null $currentUser
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 * @var array{review: int, pages: int, messages: int, payments: int}|null $badges
 * @var bool|null $paymentsEnabled
 */
$currentUser ??= $this->getRequest()->getAttribute('identity')?->getOriginalData()?->toArray();
$currentChangeset ??= null;
$badges ??= ['review' => 0, 'pages' => 0, 'messages' => 0, 'payments' => 0];
$paymentsEnabled ??= false;
$role = $currentUser['role'] ?? null;
$admin = $role === 'admin';
$here = rtrim($this->getRequest()->getPath(), '/') ?: '/';
$title = (string)$this->fetch('title');

// The menu: section headers and links. A link is active on its own address and below it.
$menu = [
    ['header' => 'Content'],
    ['url' => '/admin', 'label' => 'Dashboard', 'icon' => 'speedometer2'],
    ['url' => '/admin/changesets', 'label' => 'Changesets', 'icon' => 'layers',
        'badge' => $badges['review'] ? [$badges['review'] . ' to review', 'text-bg-warning', 'changesets ready for review'] : null],
    ['url' => '/admin/pages', 'label' => 'Pages', 'icon' => 'file-earmark-text',
        'badge' => $badges['pages'] ? [$badges['pages'] . ' edited', 'text-bg-info', 'pages changed in your changeset'] : null],
    ['url' => '/admin/menus', 'href' => '/admin/menus/main', 'label' => 'Menus', 'icon' => 'list-nested'],
    ['url' => '/admin/library', 'label' => 'Media', 'icon' => 'images'],
];
if ($admin) {
    $menu[] = ['header' => 'Visitors'];
    $menu[] = ['url' => '/admin/messages', 'label' => 'Messages', 'icon' => 'envelope',
        'badge' => $badges['messages'] ? [(string)$badges['messages'], 'text-bg-danger', 'messages to handle'] : null];
    if ($paymentsEnabled) {
        $menu[] = ['url' => '/admin/payments', 'label' => 'Payments', 'icon' => 'credit-card',
            'badge' => $badges['payments'] ? [$badges['payments'] . ' new', 'text-bg-success', 'new payments'] : null];
    }
    $menu[] = ['header' => 'Site'];
    $menu[] = ['url' => '/admin/settings', 'label' => 'Settings', 'icon' => 'gear'];
    if (!$paymentsEnabled) {
        $menu[] = ['url' => '/admin/payments', 'label' => 'Payments', 'icon' => 'credit-card'];
    }
    $menu[] = ['url' => '/admin/import', 'label' => 'Import', 'icon' => 'box-arrow-in-down'];
    $menu[] = ['header' => 'Access'];
    $menu[] = ['url' => '/admin/people', 'label' => 'People', 'icon' => 'people'];
    $menu[] = ['url' => '/admin/bots', 'label' => 'Bots', 'icon' => 'robot'];
    $menu[] = ['url' => '/admin/audit', 'label' => 'Audit log', 'icon' => 'clock-history'];
    $menu[] = ['header' => 'System'];
    $menu[] = ['url' => '/admin/system', 'label' => 'System information', 'icon' => 'info-circle'];
}
$section = null;
foreach ($menu as $i => $item) {
    if (isset($item['url'])) {
        $active = $item['url'] === '/admin' ? $here === '/admin' : ($here === $item['url'] || str_starts_with($here, $item['url'] . '/'));
        $menu[$i]['active'] = $active;
        if ($active) {
            $section = $item;
        }
    }
}
$heading = (string)$this->fetch('heading') ?: h($title);
// Breadcrumbs: Home, then the menu's section; the last one is where one is.
$crumbs = [['Home', $here === '/admin' ? null : '/admin']];
if ($section && $section['url'] !== '/admin') {
    $sectionUrl = $section['href'] ?? $section['url'];
    $crumbs[] = [$section['label'], $here === $sectionUrl ? null : $sectionUrl];
}
$attention = [
    ['count' => $badges['review'], 'url' => '/admin/changesets', 'icon' => 'layers', 'text' => '%d changeset(s) ready for review'],
    ['count' => $badges['messages'], 'url' => '/admin/messages', 'icon' => 'envelope', 'text' => '%d message(s) to handle'],
    ['count' => $badges['payments'], 'url' => '/admin/payments', 'icon' => 'credit-card', 'text' => '%d new payment(s)'],
];
$attentionTotal = array_sum(array_column($attention, 'count'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($title ?: 'Imprimatur') ?> · Imprimatur admin</title>
    <?= $this->element('icon_links') ?>
    <script>
        // Light, dark or the system's, as chosen in the top bar (AdminLTE keeps it in lte-theme),
        // applied before the page paints.
        (() => {
            let theme = null;
            try { theme = localStorage.getItem('lte-theme'); } catch (e) {}
            if (theme !== 'light' && theme !== 'dark') {
                theme = window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
            }
            document.documentElement.dataset.bsTheme = theme;
            document.documentElement.dataset.lteThemeResolved = '';
        })();
    </script>
    <link rel="stylesheet" href="/css/admin/adminlte.min.css">
    <link rel="stylesheet" href="/css/admin/bootstrap-icons.min.css">
    <link rel="stylesheet" href="/css/admin/admin.css">
    <script src="/js/bootstrap.bundle.min.js" defer></script>
    <script src="/js/admin/adminlte.min.js" defer></script>
    <?= $this->fetch('script') ?>
</head>
<?php if (!$currentUser) : ?>
<body class="login-page bg-body-secondary">
    <main class="login-box">
        <div class="login-logo"><a href="/admin"><img src="/icon-192.png" alt="" width="40" height="40" class="rounded me-2 align-text-bottom"><b>Imprimatur</b></a></div>
        <div class="card card-outline card-primary">
            <div class="card-body login-card-body">
                <?= $this->Flash->render() ?>
                <?= $this->fetch('content') ?>
            </div>
        </div>
    </main>
</body>
<?php else : ?>
<body class="layout-fixed sidebar-expand-lg sidebar-mini bg-body-tertiary">
<div class="app-wrapper">
    <nav class="app-header navbar navbar-expand bg-body" aria-label="Top bar">
        <div class="container-fluid">
            <ul class="navbar-nav">
                <li class="nav-item">
                    <a class="nav-link" data-lte-toggle="sidebar" href="#" role="button" aria-label="Show or hide the menu"><i class="bi bi-list" aria-hidden="true"></i></a>
                </li>
            </ul>
<?php if ($currentChangeset) : ?>
            <div class="working-changeset d-flex align-items-center gap-2 ms-1 me-2 text-truncate">
                <span class="text-body-secondary d-none d-md-inline">Working in</span>
                <a class="fw-semibold text-truncate" href="/admin/changesets/<?= (int)$currentChangeset->get('id') ?>"><?= h($currentChangeset->get('title')) ?></a>
                <span class="badge rounded-pill text-bg-secondary d-none d-sm-inline"><?= h(str_replace('_', ' ', (string)$currentChangeset->get('state'))) ?></span>
                <a class="btn btn-sm btn-light border rounded-pill d-none d-sm-inline-block" href="/admin/preview/<?= (int)$currentChangeset->get('id') ?>/" target="_blank" rel="noopener">Preview <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
            </div>
<?php endif; ?>
            <ul class="navbar-nav ms-auto">
                <li class="nav-item dropdown">
                    <button class="btn btn-link nav-link" type="button" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Colour scheme">
                        <i class="bi bi-sun-fill d-none" data-lte-theme-icon="light" aria-hidden="true"></i>
                        <i class="bi bi-moon-stars-fill d-none" data-lte-theme-icon="dark" aria-hidden="true"></i>
                        <i class="bi bi-circle-half" data-lte-theme-icon="auto" aria-hidden="true"></i>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><button type="button" class="dropdown-item d-flex align-items-center" data-bs-theme-value="light"><i class="bi bi-sun-fill me-2" aria-hidden="true"></i>Light<i class="bi bi-check-lg ms-auto d-none" aria-hidden="true"></i></button></li>
                        <li><button type="button" class="dropdown-item d-flex align-items-center" data-bs-theme-value="dark"><i class="bi bi-moon-stars-fill me-2" aria-hidden="true"></i>Dark<i class="bi bi-check-lg ms-auto d-none" aria-hidden="true"></i></button></li>
                        <li><button type="button" class="dropdown-item d-flex align-items-center" data-bs-theme-value="auto"><i class="bi bi-circle-half me-2" aria-hidden="true"></i>Like the system<i class="bi bi-check-lg ms-auto d-none" aria-hidden="true"></i></button></li>
                    </ul>
                </li>
                <li class="nav-item dropdown">
                    <button class="btn btn-link nav-link" type="button" data-bs-toggle="dropdown" aria-expanded="false"
                        aria-label="<?= $attentionTotal ? h(sprintf('Needs attention: %d', $attentionTotal)) : 'Nothing needs attention' ?>">
                        <i class="bi bi-bell" aria-hidden="true"></i>
<?php if ($attentionTotal) : ?>
                        <span class="navbar-badge badge text-bg-danger"><?= $attentionTotal ?></span>
<?php endif; ?>
                    </button>
                    <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end">
                        <span class="dropdown-item dropdown-header"><?= $attentionTotal ? 'Needs your attention' : 'Nothing needs your attention' ?></span>
<?php foreach ($attention as $item) :
    if (!$item['count']) {
        continue;
    }
    ?>
                        <div class="dropdown-divider"></div>
                        <a href="<?= h($item['url']) ?>" class="dropdown-item"><i class="bi bi-<?= h($item['icon']) ?> me-2" aria-hidden="true"></i><?= h(sprintf($item['text'], $item['count'])) ?></a>
<?php endforeach; ?>
                    </div>
                </li>
                <li class="nav-item dropdown">
                    <button class="btn btn-link nav-link d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <span class="user-initial" aria-hidden="true"><?= h(mb_strtoupper(mb_substr((string)($currentUser['username'] ?? '?'), 0, 1))) ?></span>
                        <span class="d-none d-md-inline"><?= h($currentUser['username'] ?? '') ?></span>
                        <span class="badge rounded-pill text-bg-light border d-none d-md-inline"><?= h((string)$role) ?></span>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><a class="dropdown-item" href="/admin/profile"><i class="bi bi-person me-2" aria-hidden="true"></i>Profile</a></li>
                        <li><a class="dropdown-item" href="/admin/password"><i class="bi bi-key me-2" aria-hidden="true"></i>Change password</a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="/admin/logout"><i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>Sign out</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </nav>

    <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark" data-enable-persistence="true">
        <div class="sidebar-brand">
            <a href="/admin" class="brand-link">
                <img src="/icon-192.png" alt="" class="brand-image rounded shadow-sm">
                <span class="brand-text fw-semibold">Imprimatur</span>
            </a>
        </div>
        <div class="sidebar-wrapper">
            <nav class="mt-2" aria-label="Admin menu">
                <ul class="nav sidebar-menu flex-column" role="list">
<?php foreach ($menu as $item) : ?>
<?php if (isset($item['header'])) : ?>
                    <li class="nav-header"><?= h($item['header']) ?></li>
<?php else : ?>
                    <li class="nav-item">
                        <a href="<?= h($item['href'] ?? $item['url']) ?>" class="nav-link<?= $item['active'] ? ' active' : '' ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>>
                            <i class="nav-icon bi bi-<?= h($item['icon']) ?>" aria-hidden="true"></i>
                            <p><?= h($item['label']) ?><?php if (!empty($item['badge'])) :
                                ?> <span class="nav-badge badge rounded-pill <?= h($item['badge'][1]) ?>"><span class="visually-hidden">(</span><?= h($item['badge'][0]) ?><span class="visually-hidden">)</span></span><?php
                               endif; ?></p>
                        </a>
                    </li>
<?php endif; ?>
<?php endforeach; ?>
                    <li class="nav-header"></li>
                    <li class="nav-item">
                        <a href="/" class="nav-link" target="_blank" rel="noopener">
                            <i class="nav-icon bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            <p>View the site</p>
                        </a>
                    </li>
                </ul>
            </nav>
        </div>
    </aside>

    <main class="app-main">
        <div class="app-content-header">
            <div class="container-fluid">
                <nav aria-label="Breadcrumb">
                    <ol class="breadcrumb small mb-1">
<?php foreach ($crumbs as [$label, $url]) : ?>
<?php if ($url === null) : ?>
                        <li class="breadcrumb-item active" aria-current="page"><?= h($label) ?></li>
<?php else : ?>
                        <li class="breadcrumb-item"><a href="<?= h($url) ?>"><?= h($label) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
                    </ol>
                </nav>
                <div class="d-flex flex-wrap gap-3 align-items-center">
                    <div class="me-auto" style="min-width: 0">
                        <h1 class="h3 mb-0"><?= $heading ?></h1>
<?php if ($this->fetch('subtitle')) : ?>
                        <div class="text-body-secondary mt-1"><?= $this->fetch('subtitle') ?></div>
<?php endif; ?>
                    </div>
<?php if ($this->fetch('actions')) : ?>
                    <div class="d-flex flex-wrap gap-2 align-items-center"><?= $this->fetch('actions') ?></div>
<?php endif; ?>
                </div>
            </div>
        </div>
        <div class="app-content">
            <div class="container-fluid">
                <?= $this->Flash->render() ?>
                <?= $this->fetch('content') ?>
            </div>
        </div>
    </main>

    <footer class="app-footer small d-flex flex-wrap gap-2">
        <span>Imprimatur <?= h((string)(env('APP_VERSION') ?: 'dev')) ?></span>
        <a class="ms-auto" href="/" target="_blank" rel="noopener">View the site <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i></a>
    </footer>
</div>
</body>
<?php endif; ?>
</html>
