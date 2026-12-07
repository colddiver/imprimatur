<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\Cake\Datasource\EntityInterface> $assets
 * @var array<int, int|null> $drafts
 * @var array<string, list<array<string, mixed>>> $usage Live pages using each asset.
 * @var bool $unusedOnly
 * @var array<string, list<int>> $needed Assets open changesets need, with those changesets.
 * @var bool $canDelete Admin, on the unused list.
 */
$this->assign('title', 'Media');
$csrf = h($this->getRequest()->getAttribute('csrfToken'));
?>
<form class="card card-outline card-primary card-body mb-4" method="post" action="/admin/library/upload" enctype="multipart/form-data">
    <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-4"><label class="form-label" for="file">File</label><input class="form-control" type="file" id="file" name="file" required accept="image/jpeg,image/png,image/webp,image/avif,image/gif,image/svg+xml,application/pdf,video/mp4"></div>
        <div class="col-md-3"><label class="form-label" for="name">Name</label><input class="form-control font-monospace" id="name" name="name" placeholder="from the file name" pattern="[a-z0-9]+(-[a-z0-9]+)*"></div>
        <div class="col-md-3"><label class="form-label" for="alt">Alt text</label><input class="form-control" id="alt" name="alt" maxlength="500" placeholder="What the image shows"></div>
        <div class="col-md-2"><button class="btn btn-primary w-100" type="submit">Upload</button></div>
    </div>
    <div class="form-text">JPEG, PNG, WebP, AVIF, GIF, SVG, PDF or MP4, up to 25 MB. Photos lose their EXIF data (including location); SVG drawings lose scripts and outside links. An existing name adds a new version.</div>
</form>

<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link<?= $unusedOnly ? '' : ' active' ?>" href="/admin/library">All</a></li>
    <li class="nav-item"><a class="nav-link<?= $unusedOnly ? ' active' : '' ?>" href="/admin/library?unused=1">Not on any live page</a></li>
</ul>
<?php if ($unusedOnly && !$assets) : ?>
<div class="callout callout-success">Every file is used on the live site.</div>
<?php endif; ?>
<?php if ($canDelete && $assets) : ?>
<form method="post" action="/admin/library/delete" id="delete-media">
    <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
    <div class="d-flex flex-wrap gap-3 align-items-center mb-2">
        <div class="form-check mb-0">
            <input class="form-check-input" type="checkbox" id="select-all">
            <label class="form-check-label" for="select-all">Select all</label>
        </div>
        <button class="btn btn-sm btn-outline-danger" type="submit" id="delete-selected" disabled>Delete selected</button>
        <small class="text-body-secondary">Nothing on the live site changes. Media a changeset still needs can't be deleted.</small>
    </div>
</form>
<?php endif; ?>
<?php if ($assets) : ?>
<div class="card"><div class="list-group list-group-flush">
<?php foreach ($assets as $asset) :
    $name = (string)$asset->get('name');
    $published = $asset->get('published_version');
    $draft = $drafts[(int)$asset->get('id')] ?? null;
    $thumb = $draft ?? $published?->get('id');
    $pages = count($usage[$name] ?? []);
    $neededBy = $needed[$name] ?? [];
    ?>
    <div class="list-group-item list-group-item-action d-flex gap-3 align-items-center position-relative">
<?php if ($canDelete) : ?>
        <input class="form-check-input flex-shrink-0 position-relative z-2" type="checkbox" name="names[]" value="<?= h($name) ?>" form="delete-media"
            aria-label="Select media:<?= h($name) ?>"<?= $neededBy ? ' disabled' : '' ?>>
<?php endif; ?>
<?php if ($thumb) : ?>
        <img class="thumb" src="/admin/media/<?= (int)$thumb ?>" alt="">
<?php else : ?>
        <span class="thumb d-inline-block"></span>
<?php endif; ?>
        <span><a class="stretched-link text-reset text-decoration-none" href="/admin/library/<?= h($name) ?>"><code>media:<?= h($name) ?></code></a><br><small class="text-body-secondary"><?= h((string)($published?->get('alt') ?? '')) ?></small></span>
        <span class="ms-auto text-end flex-shrink-1" style="min-width: 0">
            <small class="text-body-secondary d-block"><?= $pages ? sprintf('%d page%s', $pages, $pages === 1 ? '' : 's') : 'unused' ?></small>
<?php if ($neededBy) : ?><span class="badge text-bg-info text-wrap">in changeset <?= h(implode(', ', $neededBy)) ?></span><?php endif; ?>
<?php if ($draft) : ?><span class="badge text-bg-warning text-wrap">new version in changeset</span><?php endif; ?>
<?php if (!$published) : ?><span class="badge text-bg-secondary text-wrap">not published</span><?php endif; ?>
        </span>
    </div>
<?php endforeach; ?>
</div></div>
<?php endif; ?>
<?php if ($canDelete && $assets) : ?>
<script>
(() => {
    const boxes = [...document.querySelectorAll('input[name="names[]"]:not(:disabled)')];
    const all = document.getElementById('select-all');
    const button = document.getElementById('delete-selected');
    const form = document.getElementById('delete-media');
    const update = () => {
        const n = boxes.filter((b) => b.checked).length;
        button.disabled = n === 0;
        button.textContent = n ? `Delete ${n} selected` : 'Delete selected';
        all.checked = n > 0 && n === boxes.length;
        all.indeterminate = n > 0 && n < boxes.length;
    };
    all.disabled = boxes.length === 0;
    all.addEventListener('change', () => { boxes.forEach((b) => { b.checked = all.checked; }); update(); });
    boxes.forEach((b) => b.addEventListener('change', update));
    // The checkboxes are outside the form (form="delete-media"), so count them here rather than
    // with form.querySelectorAll, which only sees the form's descendants.
    form.addEventListener('submit', (e) => {
        const n = boxes.filter((b) => b.checked).length;
        if (n === 0 || !confirm(`Delete ${n} media? Their files are deleted. This can't be undone, and a revert to an old publish won't bring them back.`)) {
            e.preventDefault();
        }
    });
})();
</script>
<?php endif; ?>
