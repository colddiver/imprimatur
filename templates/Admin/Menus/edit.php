<?php
/**
 * @var \App\View\AppView $this
 * @var string $name
 * @var list<string> $menus
 * @var string $text
 * @var list<array{id: int, title: string, path: string|null}> $pages
 */
$this->assign('title', 'Menu: ' . $name);
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <h1 class="h3 mb-0">Menus</h1>
    <ul class="nav nav-pills ms-3">
<?php foreach ($menus as $menu) : ?>
        <li class="nav-item"><a class="nav-link<?= $menu === $name ? ' active' : '' ?>" href="/admin/menus/<?= h($menu) ?>"><?= h($menu) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<div class="row g-4">
    <div class="col-lg-7">
        <form method="post">
            <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
            <div id="menu-builder" class="mb-2" hidden
                data-pages="<?= h((string)json_encode(array_map(fn($p) => ['id' => $p['id'], 'title' => $p['title']], $pages))) ?>"></div>
            <div id="menu-text">
                <label class="form-label" for="entries">Entries, one per line</label>
                <textarea class="form-control markdown-editor" style="min-height: 18rem" id="entries" name="entries"><?= h($text) ?></textarea>
                <div class="form-text mb-3"><code>Label | page:ID</code> or <code>Label | https://…</code>. Indent by two spaces for a submenu (two levels at most).</div>
            </div>
            <button class="btn btn-primary" type="submit">Save in the changeset</button>
        </form>
    </div>
    <div class="col-lg-5">
        <h2 class="h6">Pages</h2>
        <ul class="list-unstyled small">
<?php foreach ($pages as $page) : ?>
            <li><code>page:<?= (int)$page['id'] ?></code> <?= h($page['title']) ?> <span class="text-body-secondary"><?= h((string)$page['path']) ?></span></li>
<?php endforeach; ?>
        </ul>
    </div>
</div>
<?php $this->append('script'); ?>
    <script src="/js/admin/sortable.min.js" defer></script>
    <script src="/js/admin/menu-editor.js" defer></script>
<?php $this->end(); ?>
