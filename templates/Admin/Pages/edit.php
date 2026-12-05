<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $page
 * @var array<string, string> $parents
 * @var list<string> $layouts
 * @var array<string, array<string, mixed>> $components
 * @var string|null $path
 * @var list<array{id: int, title: string, path: string|null}> $pagesForLinks
 * @var list<string> $mediaNames
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 * @var array<string, mixed> $editorContext
 * @var bool $editorBuilt The WYSIWYG editor's bundle exists (built by the image, or npm run build in editor/).
 */
$isNew = empty($page['id']);
$this->assign('title', $isNew ? 'New page' : 'Edit: ' . $page['title']);
?>
<div class="d-flex flex-wrap gap-2 align-items-center mb-3">
    <h1 class="h3 mb-0"><?= $isNew ? 'New page' : h($page['title']) ?></h1>
<?php if ($path && $currentChangeset) : ?>
    <a class="btn btn-outline-primary ms-auto" href="/admin/preview/<?= (int)$currentChangeset->get('id') . h($path) ?>" target="_blank" rel="noopener">Preview this page</a>
<?php endif; ?>
</div>
<?php if (!$currentChangeset) : ?>
<div class="alert alert-info">Saving starts a new changeset. Nothing goes live until it is published.</div>
<?php endif; ?>

<form method="post">
    <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="mb-3">
                <label class="form-label" for="title">Title</label>
                <input class="form-control form-control-lg" id="title" name="title" value="<?= h($page['title']) ?>" required maxlength="255">
            </div>
            <div class="mb-3">
                <label class="form-label" for="body">Content</label>
                <textarea class="form-control markdown-editor" id="body" name="body" spellcheck="true"<?= $editorBuilt ? ' data-editor="' . h((string)json_encode($editorContext, JSON_UNESCAPED_SLASHES)) . '"' : '' ?>><?= h($page['body']) ?></textarea>
                <div class="form-text">In Markdown: links to pages <code>[text](page:ID)</code>, images <code>![alt](media:name)</code>, components below.</div>
            </div>
            <button class="btn btn-primary" type="submit">Save in the changeset</button>
        </div>
        <div class="col-lg-4">
            <div class="mb-3">
                <label class="form-label" for="slug">Slug (address)</label>
                <input class="form-control font-monospace" id="slug" name="slug" value="<?= h($page['slug']) ?>" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120">
                <div class="form-text"><?= $path ? 'Now at <code>' . h($path) . '</code>. ' : '' ?>A top-level page with the slug <code>home</code> is the home page.</div>
            </div>
<?php if ($isNew) : ?>
            <div class="mb-3">
                <label class="form-label" for="parent_id">Parent page</label>
                <select class="form-select" id="parent_id" name="parent_id">
<?php foreach ($parents as $value => $label) : ?>
                    <option value="<?= h((string)$value) ?>"<?= (string)($page['parent_id'] ?? '') === (string)$value ? ' selected' : '' ?>><?= h($label) ?></option>
<?php endforeach; ?>
                </select>
            </div>
<?php endif; ?>
            <div class="mb-3">
                <label class="form-label" for="layout">Layout</label>
                <select class="form-select" id="layout" name="layout">
<?php foreach ($layouts as $layout) : ?>
                    <option<?= $page['layout'] === $layout ? ' selected' : '' ?>><?= h($layout) ?></option>
<?php endforeach; ?>
                </select>
            </div>
            <div class="mb-3">
                <label class="form-label" for="meta_description">Meta description</label>
                <textarea class="form-control" id="meta_description" name="meta_description" rows="3" maxlength="320"><?= h((string)$page['meta_description']) ?></textarea>
                <div class="form-text">Shown by search engines and link previews.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="excerpt">Excerpt</label>
                <textarea class="form-control" id="excerpt" name="excerpt" rows="2"><?= h((string)$page['excerpt']) ?></textarea>
                <div class="form-text">Shown in the parent page's list of subpages.</div>
            </div>
            <details class="mb-3">
                <summary>Components</summary>
                <ul class="small mt-2">
<?php foreach ($components as $name => $def) : ?>
                    <li><code><?= $def['leaf'] ? '::' : ':::' ?><?= h($name) ?><?= $def['label'] !== 'none' ? '[Label]' : '' ?><?= $def['attributes'] ? '{' . h(implode(' ', array_map(fn ($a) => $a . '=…', array_keys($def['attributes'])))) . '}' : '' ?></code></li>
<?php endforeach; ?>
                </ul>
                <div class="small text-body-secondary">Containers end with <code>:::</code>; an outer one nesting others uses more colons (<code>::::cards</code>).</div>
            </details>
            <details class="mb-3">
                <summary>Page IDs for links</summary>
                <ul class="small mt-2">
<?php foreach ($pagesForLinks as $p) : ?>
                    <li><code>page:<?= (int)$p['id'] ?></code> <?= h($p['title']) ?></li>
<?php endforeach; ?>
                </ul>
            </details>
            <details>
                <summary>Media names</summary>
                <ul class="small mt-2">
<?php foreach ($mediaNames as $name) : ?>
                    <li><code>media:<?= h($name) ?></code></li>
<?php endforeach; ?>
                </ul>
            </details>
        </div>
    </div>
</form>
<?php if ($editorBuilt) : ?>
<?php $this->append('script'); ?>
    <link rel="stylesheet" href="/js/admin/editor/editor.css">
    <script src="/js/admin/editor/editor.js" defer></script>
<?php $this->end(); ?>
<?php endif; ?>
