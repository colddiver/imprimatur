<?php
/**
 * @var \App\View\AppView $this
 * @var string $name
 * @var array<string, string> $menus Their labels, by name.
 * @var string $text
 * @var bool $inherits This language has no such menu yet.
 * @var list<array{id: int, title: string, path: string|null}> $pages
 */
$this->assign('title', 'Menu: ' . $name);
$this->assign('heading', 'Menus');
?>
<div class="mb-3">
    <ul class="nav nav-pills">
<?php foreach ($menus as $menu => $label) : ?>
        <li class="nav-item"><a class="nav-link<?= $menu === $name ? ' active' : '' ?>" href="/admin/menus/<?= h($menu) ?>"><?= h($label) ?></a></li>
<?php endforeach; ?>
    </ul>
</div>
<?php if ($inherits) : ?>
<div class="callout callout-info">Empty, so the site uses the main language's menu here, leading to the translated pages with their titles. Add entries to give this language a menu of its own.</div>
<?php endif; ?>
<div class="row g-4">
    <div class="col-lg-7">
        <form method="post" class="card card-outline card-primary card-body">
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
        <section class="card"><div class="card-header"><h2 class="card-title h6 mb-0">Pages</h2></div>
        <ul class="list-unstyled small card-body mb-0">
<?php foreach ($pages as $page) : ?>
            <li><code>page:<?= (int)$page['id'] ?></code> <?= h($page['title']) ?> <span class="text-body-secondary"><?= h((string)$page['path']) ?></span></li>
<?php endforeach; ?>
        </ul>
        </section>
    </div>
</div>
<?php $this->append('script'); ?>
    <script src="/js/admin/sortable.min.js" defer></script>
    <script src="/js/admin/menu-editor.js" defer></script>
<?php $this->end(); ?>
