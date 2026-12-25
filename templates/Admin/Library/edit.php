<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $asset
 * @var \Cake\Datasource\EntityInterface|null $version
 * @var iterable<\Cake\Datasource\EntityInterface> $versions
 * @var list<array{id: int, title: string, path: string}> $livePages
 * @var list<array{id: int, title: string}> $draftChangesets
 * @var list<int> $inUse Versions open changesets use.
 * @var bool $isAdmin
 * @var bool $changesetVersion An open changeset has a new version of it.
 * @var \App\Site\Languages $languages
 */

use App\Site\Languages;

$translations = (array)$version?->get('translations');
$name = (string)$asset->get('name');
$this->assign('title', 'media:' . $name);
$csrf = h($this->getRequest()->getAttribute('csrfToken'));
$isImage = $version && str_starts_with((string)$version->get('mime_type'), 'image/');
$this->assign('heading', '<code>media:' . h($name) . '</code>');
?>
<div class="row g-4">
    <div class="col-lg-6">
<?php if ($version && $isImage) : ?>
        <div class="card card-body">
        <img class="img-fluid rounded border" src="/admin/media/<?= (int)$version->get('id') ?>" alt="<?= h((string)$version->get('alt')) ?>">
        <p class="small text-body-secondary mt-2"><?= (int)$version->get('width') ?> × <?= (int)$version->get('height') ?> · <?= h($version->get('mime_type')) ?> · <?= number_format((int)$version->get('size') / 1024) ?> KB</p>
        </div>
<?php elseif ($version) : ?>
        <p class="card card-body"><a href="/admin/media/<?= (int)$version->get('id') ?>"><?= h((string)$version->get('original_name') ?: $name) ?></a> (<?= h($version->get('mime_type')) ?>)</p>
<?php endif; ?>
        <form class="card card-body mt-3" method="post" action="/admin/library/upload" enctype="multipart/form-data">
            <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
            <input type="hidden" name="name" value="<?= h($name) ?>">
            <input type="hidden" name="alt" value="<?= h((string)$version?->get('alt')) ?>">
            <input type="hidden" name="caption" value="<?= h((string)$version?->get('caption')) ?>">
<?php foreach ($languages->others() as $code) : ?>
<?php foreach (['alt', 'caption'] as $field) : ?>
            <input type="hidden" name="translations[<?= h($code) ?>][<?= $field ?>]" value="<?= h($translations[$code][$field] ?? '') ?>">
<?php endforeach; ?>
<?php endforeach; ?>
            <label class="form-label" for="file">Replace with a new version</label>
            <div class="d-flex gap-2"><input class="form-control" type="file" id="file" name="file" required><button class="btn btn-outline-primary">Upload</button></div>
            <div class="form-text">Pages using <code>media:<?= h($name) ?></code> show the new version once the changeset is published.</div>
        </form>
    </div>
    <div class="col-lg-6">
<?php if ($version) : ?>
        <form class="card card-outline card-primary card-body" method="post">
            <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
            <div class="mb-3"><label class="form-label" for="alt">Alt text</label><input class="form-control" id="alt" name="alt" value="<?= h((string)$version->get('alt')) ?>" maxlength="500"></div>
            <div class="mb-3"><label class="form-label" for="caption">Caption</label><input class="form-control" id="caption" name="caption" value="<?= h((string)$version->get('caption')) ?>" maxlength="1000"></div>
<?php foreach ($languages->others() as $code) : ?>
            <fieldset class="mb-3 border rounded p-3">
                <legend class="form-label fs-6 float-none w-auto px-2 mb-0">In <?= h(Languages::name($code)) ?> <small class="text-body-secondary">(empty: as above)</small></legend>
<?php foreach (['alt' => ['Alt text', 500], 'caption' => ['Caption', 1000]] as $field => [$label, $limit]) : ?>
                <div class="mb-2"><label class="form-label" for="<?= h($field . '_' . $code) ?>"><?= h($label) ?></label><input class="form-control" id="<?= h($field . '_' . $code) ?>" name="translations[<?= h($code) ?>][<?= $field ?>]" lang="<?= h($code) ?>" value="<?= h($translations[$code][$field] ?? '') ?>" maxlength="<?= $limit ?>"></div>
<?php endforeach; ?>
            </fieldset>
<?php endforeach; ?>
<?php if ($isImage) : ?>
            <div class="row g-2 mb-3">
                <div class="col"><label class="form-label" for="focal_x">Focal point, across (0–1)</label><input class="form-control" type="number" step="0.05" min="0" max="1" id="focal_x" name="focal_x" value="<?= h((string)$version->get('focal_x')) ?>"></div>
                <div class="col"><label class="form-label" for="focal_y">Focal point, down (0–1)</label><input class="form-control" type="number" step="0.05" min="0" max="1" id="focal_y" name="focal_y" value="<?= h((string)$version->get('focal_y')) ?>"></div>
            </div>
            <div class="form-text mb-3">Where the subject is, so themes crop around it. 0.5, 0.5 is the center.</div>
<?php endif; ?>
            <button class="btn btn-primary">Save in the changeset</button>
        </form>
<?php endif; ?>
        <section class="card mt-4"><div class="card-header"><h2 class="card-title h6 mb-0">Used on</h2></div><div class="card-body">
<?php if (!$livePages && !$draftChangesets) : ?>
        <p class="small text-body-secondary">No page uses it, live or in a changeset.</p>
<?php if ($isAdmin && !$changesetVersion) : ?>
        <form method="post" action="/admin/library/delete"
            onsubmit="return confirm('Delete media:<?= h($name) ?>? Its files are deleted. This can\'t be undone.')">
            <input type="hidden" name="_csrfToken" value="<?= $csrf ?>">
            <input type="hidden" name="names[]" value="<?= h($name) ?>">
            <button class="btn btn-sm btn-outline-danger">Delete this media</button>
        </form>
<?php endif; ?>
<?php else : ?>
        <ul class="small">
<?php foreach ($livePages as $page) : ?>
            <li><a href="/admin/pages/<?= (int)$page['id'] ?>"><?= h($page['title']) ?></a> <code><?= h($page['path']) ?></code></li>
<?php endforeach; ?>
<?php foreach ($draftChangesets as $cs) : ?>
            <li>Changeset <a href="/admin/changesets/<?= (int)$cs['id'] ?>"><?= (int)$cs['id'] ?>: <?= h($cs['title']) ?></a> <span class="badge text-bg-warning">draft</span></li>
<?php endforeach; ?>
        </ul>
<?php endif; ?>
        </div></section>

        <section class="card mt-4"><div class="card-header"><h2 class="card-title h6 mb-0">Versions</h2></div><div class="card-body">
        <ul class="small list-unstyled mb-0">
<?php foreach ($versions as $v) :
    $live = (int)$v->get('id') === (int)$asset->get('published_version_id');
    $purged = $v->get('purged') !== null;
    ?>
            <li class="d-flex flex-wrap gap-2 align-items-center mb-1">
                <?= $live ? '<span class="badge text-bg-success">live</span>' : '' ?>
                <?= $purged ? '<span class="badge text-bg-secondary">file deleted</span>' : '' ?>
                <span><?= h($v->get('created')?->format('Y-m-d H:i')) ?> · <?= h((string)$v->get('alt')) ?> · <code><?= h(substr((string)$v->get('sha256'), 0, 10)) ?></code> · <?= number_format((int)$v->get('size') / 1024) ?> KB</span>
<?php if ($isAdmin && !$live && !$purged && !in_array((int)$v->get('id'), $inUse, true)) : ?>
                <form method="post" action="/admin/library/<?= h($name) ?>/versions/<?= (int)$v->get('id') ?>/delete" class="ms-auto"
                    onsubmit="return confirm('Delete this old version\'s file? Reverting to a publish that used it will no longer bring the image back.')">
                    <input type="hidden" name="_csrfToken" value="<?= $csrf ?>"><button class="btn btn-sm btn-link text-danger p-0">Delete file</button>
                </form>
<?php endif; ?>
            </li>
<?php endforeach; ?>
        </ul>
        </div></section>
    </div>
</div>
