<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $page
 * @var array<string, string> $parents
 * @var array<string, string> $layouts What each of the theme's layouts is for, by name.
 * @var array<string, array<string, mixed>> $components
 * @var string|null $path
 * @var list<array{id: int, title: string, path: string|null}> $pagesForLinks
 * @var list<string> $mediaNames
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 * @var array<string, mixed> $editorContext
 * @var bool $editorBuilt The WYSIWYG editor's bundle exists (built by the image, or npm run build in editor/).
 * @var array<string, string> $patterns Page patterns a new page can start from, by key.
 * @var string|null $pattern The one this new page started from.
 */
$isNew = empty($page['id']);
$pattern ??= null;
$this->assign('title', $isNew ? (($page['type'] ?? 'page') === 'post' ? 'New post' : 'New page') : 'Edit: ' . $page['title']);
?>
<?php $this->assign('heading', $isNew ? (($page['type'] ?? 'page') === 'post' ? 'New post' : 'New page') : h($page['title'])); ?>
<?php if ($path && $currentChangeset) : ?>
<?php $this->start('actions'); ?>
    <a class="btn btn-outline-primary" href="/admin/preview/<?= (int)$currentChangeset->get('id') . h($path) ?>" target="_blank" rel="noopener"><i class="bi bi-eye" aria-hidden="true"></i> Preview this page</a>
<?php $this->end(); ?>
<?php endif; ?>
<?php if ($isNew && $patterns) : ?>
<nav class="mb-3 small" aria-label="Start from a pattern">
    Start from:
<?php $parentQuery = !empty($page['parent_id']) ? '&parent=' . (int)$page['parent_id'] : ''; ?>
    <a href="/admin/pages/add<?= $parentQuery !== '' ? '?' . ltrim($parentQuery, '&') : '' ?>"<?= $pattern === null ? ' aria-current="page" class="fw-semibold text-body"' : '' ?>>a blank page</a>
<?php foreach ($patterns as $key => $title) : ?>
    · <a href="/admin/pages/add?pattern=<?= h($key) . h($parentQuery) ?>"<?= $pattern === $key ? ' aria-current="page" class="fw-semibold text-body"' : '' ?>><?= h($title) ?></a>
<?php endforeach; ?>
<?php if ($pattern !== null) : ?>
    <div class="form-text">Replace the placeholders (the texts, <code>media:APP-…</code>, <code>page:PRIVACY-PAGE-ID</code>) before publishing; the checks show what's still missing.</div>
<?php endif; ?>
</nav>
<?php endif; ?>
<?php if (!$currentChangeset) : ?>
<div class="callout callout-info">Saving starts a new changeset. Nothing goes live until it is published.</div>
<?php endif; ?>

<form method="post">
    <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
    <div class="row g-4">
        <div class="col-lg-8">
            <div class="card card-outline card-primary"><div class="card-body">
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
            </div></div>
        </div>
        <div class="col-lg-4">
            <div class="card"><div class="card-header"><h2 class="card-title h6 mb-0">Page settings</h2></div><div class="card-body">
            <div class="mb-3">
                <label class="form-label" for="slug">Slug (address)</label>
                <input class="form-control font-monospace" id="slug" name="slug" value="<?= h($page['slug']) ?>" required pattern="[a-z0-9]+(-[a-z0-9]+)*" maxlength="120">
                <div class="form-text"><?= $path ? 'Now at <code>' . h($path) . '</code>. ' : '' ?>A top-level page with the slug <code>home</code> is the home page.</div>
            </div>
<?php if (($page['type'] ?? 'page') === 'post') : ?>
            <input type="hidden" name="type" value="post">
            <div class="mb-3">
                <label class="form-label" for="post_date">Date (UTC)</label>
                <input class="form-control" type="datetime-local" id="post_date" name="post_date" value="<?= h(str_replace(' ', 'T', (string)($page['post_date'] ?? ''))) ?>">
                <div class="form-text">Posts are listed newest first. Empty: now. A later date schedules the post: once published, visitors see it from that date.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="tags">Tags</label>
                <input class="form-control" id="tags" name="tags" value="<?= h(is_array($page['tags'] ?? null) ? implode(', ', $page['tags']) : (string)($page['tags'] ?? '')) ?>" maxlength="500">
                <div class="form-text">Separated by commas. A <code>::posts{tag="…"}</code> list can show only one tag.</div>
            </div>
<?php endif; ?>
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
                <select class="form-select" id="layout" name="layout" aria-describedby="layout-help">
<?php foreach ($layouts as $layout => $description) : ?>
                    <option<?= $page['layout'] === $layout ? ' selected' : '' ?> data-description="<?= h($description) ?>"><?= h($layout) ?></option>
<?php endforeach; ?>
                </select>
                <div class="form-text" id="layout-help"><?= h($layouts[$page['layout']] ?? '') ?></div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="meta_description">Meta description</label>
                <textarea class="form-control" id="meta_description" name="meta_description" rows="3" maxlength="320"><?= h((string)($page['meta_description'] ?? '')) ?></textarea>
                <div class="form-text">Shown by search engines and link previews.</div>
            </div>
            <div class="mb-3">
                <label class="form-label" for="excerpt">Excerpt</label>
                <textarea class="form-control" id="excerpt" name="excerpt" rows="2"><?= h((string)($page['excerpt'] ?? '')) ?></textarea>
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
            </div></div>
        </div>
    </div>
</form>
<?php $this->append('script'); ?>
    <script>
        // The help under Layout follows the chosen layout.
        document.addEventListener('DOMContentLoaded', () => {
            const select = document.getElementById('layout');
            const help = document.getElementById('layout-help');
            select?.addEventListener('change', () => {
                help.textContent = select.selectedOptions[0]?.dataset.description ?? '';
            });
        });
    </script>
<?php $this->end(); ?>
<?php if ($editorBuilt) : ?>
<?php $this->append('script'); ?>
    <link rel="stylesheet" href="/js/admin/editor/editor.css">
    <script src="/js/admin/editor/editor.js" defer></script>
<?php $this->end(); ?>
<?php endif; ?>
