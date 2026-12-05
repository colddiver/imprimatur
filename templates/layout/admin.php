<?php
/**
 * Admin layout: plain Bootstrap, independent of the public theme.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed>|null $currentUser
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 */
$currentUser ??= $this->getRequest()->getAttribute('identity')?->getOriginalData()?->toArray();
$currentChangeset ??= null;
$role = $currentUser['role'] ?? null;
$here = $this->getRequest()->getPath();
$nav = function (string $url, string $label) use ($here): string {
    $active = $url === '/admin' ? $here === '/admin' || $here === '/admin/' : str_starts_with($here, $url);

    return sprintf(
        '<li class="nav-item"><a class="nav-link%s" href="%s"%s>%s</a></li>',
        $active ? ' active' : '',
        h($url),
        $active ? ' aria-current="page"' : '',
        h($label),
    );
};
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title><?= h($this->fetch('title') ?: 'Imprimatur') ?> · Imprimatur admin</title>
    <?= $this->element('icon_links') ?>
    <script>
        document.documentElement.dataset.bsTheme =
            window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    </script>
    <link rel="stylesheet" href="/css/admin/bootstrap.min.css">
    <link rel="stylesheet" href="/css/admin/admin.css">
    <script src="/js/bootstrap.bundle.min.js" defer></script>
    <?= $this->fetch('script') ?>
</head>
<body>
<?php if ($currentUser) : ?>
    <nav class="navbar navbar-expand-lg bg-body border-bottom">
        <div class="container-fluid">
            <a class="navbar-brand fw-semibold" href="/admin">Imprimatur</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#admin-nav"
                aria-controls="admin-nav" aria-expanded="false" aria-label="Menu">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="admin-nav">
                <ul class="navbar-nav me-auto">
                    <?= $nav('/admin', 'Changesets') ?>
                    <?= $nav('/admin/pages', 'Pages') ?>
                    <?= $nav('/admin/menus/main', 'Menus') ?>
                    <?= $nav('/admin/library', 'Media') ?>
<?php if ($role === 'admin') : ?>
                    <?= $nav('/admin/messages', 'Messages') ?>
<?php if (!empty($paymentsEnabled)) : ?>
                    <?= $nav('/admin/payments', 'Payments') ?>
<?php endif; ?>
                    <?= $nav('/admin/people', 'People') ?>
                    <?= $nav('/admin/bots', 'Bots') ?>
                    <?= $nav('/admin/import', 'Import') ?>
                    <?= $nav('/admin/settings', 'Settings') ?>
<?php endif; ?>
                </ul>
                <ul class="navbar-nav">
                    <li class="nav-item"><a class="nav-link" href="/" target="_blank" rel="noopener">View the site</a></li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <?= h($currentUser['username'] ?? '') ?> <span class="badge text-bg-secondary"><?= h((string)$role) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end">
                            <li><a class="dropdown-item" href="/admin/profile">Profile</a></li>
                            <li><a class="dropdown-item" href="/admin/password">Change password</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="/admin/logout">Sign out</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
<?php if ($currentChangeset) : ?>
    <div class="bg-primary-subtle border-bottom py-2">
        <div class="container-fluid admin-main mx-auto d-flex flex-wrap gap-2 align-items-center">
            <span>Working in changeset
                <a href="/admin/changesets/<?= (int)$currentChangeset->get('id') ?>"><strong><?= h($currentChangeset->get('title')) ?></strong></a>
                <span class="badge text-bg-secondary"><?= h($currentChangeset->get('state')) ?></span>
            </span>
            <a class="btn btn-sm btn-outline-primary ms-auto" href="/admin/preview/<?= (int)$currentChangeset->get('id') ?>/" target="_blank" rel="noopener">Preview the site</a>
        </div>
    </div>
<?php endif; ?>
<?php endif; ?>
    <main class="container-fluid admin-main mx-auto py-4">
        <?= $this->Flash->render() ?>
        <?= $this->fetch('content') ?>
    </main>
</body>
</html>
