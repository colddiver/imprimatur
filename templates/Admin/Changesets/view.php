<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Changeset $changeset
 * @var list<array<string, mixed>> $items
 * @var list<array{level: string, subject: string, message: string}> $checks
 * @var bool $editable
 * @var bool $canPublish
 * @var \Cake\Datasource\EntityInterface|null $publish
 * @var string|null $publishRefusal
 * @var string $authorName
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 */
$id = (int)$changeset->get('id');
$this->assign('title', $changeset->get('title'));
$csrf = '<input type="hidden" name="_csrfToken" value="' . h($this->getRequest()->getAttribute('csrfToken')) . '">';
$errors = array_filter($checks, fn ($c) => $c['level'] === 'error');
$warnings = array_filter($checks, fn ($c) => $c['level'] === 'warning');
$isCurrent = $currentChangeset && (int)$currentChangeset->get('id') === $id;
$stateBadge = ['open' => 'secondary', 'in_review' => 'info', 'published' => 'success', 'abandoned' => 'dark'][$changeset->get('state')] ?? 'secondary';
?>
<?php
$this->assign('heading', h($changeset->get('title')) . ' <span class="badge rounded-pill text-bg-' . $stateBadge . ' align-middle fs-6">' . h(str_replace('_', ' ', $changeset->get('state'))) . '</span>');
$this->assign('subtitle', h(sprintf('Changeset %d by %s, %s', $id, $authorName, $changeset->get('created')?->format('Y-m-d H:i'))));
$this->start('actions');
?>
<?php if ($editable) : ?>
        <a class="btn btn-outline-primary" href="/admin/preview/<?= $id ?>/" target="_blank" rel="noopener"><i class="bi bi-eye" aria-hidden="true"></i> Preview</a>
<?php if (!$isCurrent) : ?>
        <form method="post" action="/admin/changesets/<?= $id ?>/select"><?= $csrf ?><button class="btn btn-outline-secondary">Work in this changeset</button></form>
<?php endif; ?>
<?php if ($changeset->get('state') === 'open') : ?>
        <form method="post" action="/admin/changesets/<?= $id ?>/submit"><?= $csrf ?><button class="btn btn-outline-info">Ready for review</button></form>
<?php endif; ?>
<?php if ($canPublish) : ?>
        <form method="post" action="/admin/changesets/<?= $id ?>/publish" onsubmit="return confirm('Publish these changes to the live site?')">
            <?= $csrf ?><button class="btn btn-success"<?= $publishRefusal ? ' disabled title="' . h($publishRefusal) . '"' : ($errors ? ' disabled title="Fix the errors first"' : '') ?>><i class="bi bi-send" aria-hidden="true"></i> Publish</button>
        </form>
<?php endif; ?>
        <form method="post" action="/admin/changesets/<?= $id ?>/abandon" onsubmit="return confirm('Abandon this changeset? Nothing in it will be published.')">
            <?= $csrf ?><button class="btn btn-outline-danger">Abandon</button>
        </form>
<?php elseif ($publish && $canPublish) : ?>
        <form method="post" action="/admin/publishes/<?= (int)$publish->get('id') ?>/revert">
            <?= $csrf ?><button class="btn btn-outline-warning"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i> Revert…</button>
        </form>
<?php endif; ?>
<?php $this->end(); ?>
<?php if ($changeset->get('description')) : ?>
<p class="mb-3"><?= nl2br(h($changeset->get('description'))) ?></p>
<?php endif; ?>
<?php if ($editable && $canPublish && $publishRefusal) : ?>
<div class="callout callout-info mb-4"><?= h($publishRefusal) ?></div>
<?php endif; ?>

<?php if ($editable && $checks) : ?>
<div class="card card-outline card-<?= $errors ? 'danger' : 'warning' ?> mb-4">
    <div class="card-header"><h2 class="card-title h6 mb-0"><?= count($errors) ?> error(s), <?= count($warnings) ?> warning(s)<?= $errors ? ' — errors block publishing' : '' ?></h2></div>
    <ul class="list-group list-group-flush">
<?php foreach ($checks as $check) : ?>
        <li class="list-group-item check-<?= h($check['level']) ?>">
            <strong><?= h(ucfirst($check['level'])) ?></strong> · <?= h($check['subject']) ?>: <?= h($check['message']) ?>
        </li>
<?php endforeach; ?>
    </ul>
</div>
<?php elseif ($editable) : ?>
<div class="callout callout-success mb-4"><i class="bi bi-check-circle" aria-hidden="true"></i> All checks pass.</div>
<?php endif; ?>

<h2 class="h5 mb-3">Changes <span class="badge rounded-pill text-bg-secondary align-middle"><?= count($items) ?></span></h2>
<?php if (!$items) : ?>
<p class="text-body-secondary">No changes yet. Edit <a href="/admin/pages">pages</a>, <a href="/admin/menus/main">menus</a> or <a href="/admin/library">media</a> while working in this changeset.</p>
<?php endif; ?>
<?php foreach ($items as $item) : ?>
<div class="card mb-3">
    <div class="card-header d-flex flex-wrap gap-2 align-items-center">
        <span class="badge text-bg-light border"><?= h($item['kind']) ?></span>
        <span><?= h($item['summary']) ?></span>
        <span class="ms-auto d-flex gap-2">
<?php if ($item['kind'] === 'revision' && $editable) : ?>
            <a class="btn btn-sm btn-outline-secondary" href="/admin/pages/<?= (int)$item['target_id'] ?>">Edit</a>
<?php endif; ?>
<?php if (!empty($item['url']) && $editable) : ?>
            <a class="btn btn-sm btn-outline-primary" href="/admin/preview/<?= $id . h($item['url']) ?>" target="_blank" rel="noopener">Preview</a>
<?php endif; ?>
<?php if ($editable) : ?>
            <form method="post" action="/admin/changesets/<?= $id ?>/remove-item" onsubmit="return confirm('Remove this change from the changeset?')">
                <?= $csrf ?><input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>">
                <button class="btn btn-sm btn-outline-danger">Remove</button>
            </form>
<?php endif; ?>
        </span>
    </div>
<?php if (!empty($item['conflict']) && $editable) : ?>
    <div class="card-body border-bottom bg-warning-subtle">
        <p class="mb-2"><strong>Conflict.</strong> <?= h($item['conflict']['message']) ?></p>
<?php if (!empty($item['conflict']['diff'])) : ?>
        <pre class="diff border rounded p-2 mb-2 bg-body"><?php foreach ($item['conflict']['diff'] as $line) :
            ?><span class="<?= h($line['op']) ?>"><?= $line['op'] === 'add' ? '+ ' : ($line['op'] === 'del' ? '− ' : '  ') ?><?= h($line['line']) ?></span><?php
        endforeach; ?></pre>
<?php endif; ?>
        <div class="d-flex flex-wrap gap-2">
            <form method="post" action="/admin/changesets/<?= $id ?>/resolve" onsubmit="return confirm('Publishing will replace the live version with this one. Continue?')">
                <?= $csrf ?><input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="choice" value="mine">
                <button class="btn btn-sm btn-warning">Keep this changeset's version</button>
            </form>
            <form method="post" action="/admin/changesets/<?= $id ?>/resolve" onsubmit="return confirm('Drop this change and keep the live version?')">
                <?= $csrf ?><input type="hidden" name="item_id" value="<?= (int)$item['id'] ?>"><input type="hidden" name="choice" value="live">
                <button class="btn btn-sm btn-outline-dark">Keep the live version</button>
            </form>
        </div>
        <p class="small text-body-secondary mt-2 mb-0">Or ask the author (or the agent) to redo the change on top of the live version.</p>
    </div>
<?php endif; ?>
<?php if (!empty($item['fields']) || !empty($item['diff'])) : ?>
    <div class="card-body">
<?php foreach ($item['fields'] ?? [] as $field => $values) : ?>
        <div class="small mb-1"><strong><?= h($field) ?>:</strong>
<?php if ($values['old'] !== null) : ?>
            <del class="text-danger"><?= h((string)$values['old']) ?></del> →
<?php endif; ?>
            <ins class="text-success"><?= h((string)$values['new']) ?></ins>
        </div>
<?php endforeach; ?>
<?php if (!empty($item['diff']) || !empty($item['rendered'])) :
    $tabs = 'diff-' . (int)$item['id'];
    ?>
        <ul class="nav nav-tabs nav-sm mt-2" role="tablist">
            <li class="nav-item" role="presentation"><button class="nav-link active py-1" data-bs-toggle="tab" data-bs-target="#<?= $tabs ?>-rendered" type="button" role="tab" aria-controls="<?= $tabs ?>-rendered" aria-selected="true">Rendered</button></li>
            <li class="nav-item" role="presentation"><button class="nav-link py-1" data-bs-toggle="tab" data-bs-target="#<?= $tabs ?>-source" type="button" role="tab" aria-controls="<?= $tabs ?>-source" aria-selected="false">Markdown</button></li>
        </ul>
        <div class="tab-content border border-top-0 rounded-bottom">
            <div class="tab-pane show active p-2 rendered-diff" id="<?= $tabs ?>-rendered" role="tabpanel">
<?php foreach ($item['rendered'] ?? [] as $block) : ?>
                <div class="rendered-<?= h($block['op']) ?>"><?php /* Rendered by the Markdown renderer, which escapes any raw HTML. */ ?><?= $block['html'] ?></div>
<?php endforeach; ?>
            </div>
            <div class="tab-pane" id="<?= $tabs ?>-source" role="tabpanel">
                <pre class="diff p-2 mb-0"><?php foreach ($item['diff'] as $line) :
                    ?><span class="<?= h($line['op']) ?>"><?= $line['op'] === 'add' ? '+ ' : ($line['op'] === 'del' ? '− ' : '  ') ?><?= h($line['line']) ?></span><?php
                endforeach; ?></pre>
            </div>
        </div>
<?php endif; ?>
    </div>
<?php elseif ($item['kind'] === 'media') : ?>
    <div class="card-body d-flex gap-3 align-items-center">
<?php if ($item['base_version_id']) : ?>
        <figure class="mb-0 text-center"><img class="thumb" src="/admin/media/<?= (int)$item['base_version_id'] ?>" alt="Previous version"><figcaption class="small text-body-secondary">before</figcaption></figure> →
<?php endif; ?>
<?php if (!empty($item['conflict']['live_version_id'])) : ?>
        <figure class="mb-0 text-center"><img class="thumb" src="/admin/media/<?= (int)$item['conflict']['live_version_id'] ?>" alt="Live version"><figcaption class="small text-body-secondary">live now</figcaption></figure> →
<?php endif; ?>
<?php if ($item['version_id']) : ?>
        <figure class="mb-0 text-center"><img class="thumb" src="/admin/media/<?= (int)$item['version_id'] ?>" alt="New version"><figcaption class="small text-body-secondary">this changeset</figcaption></figure>
<?php endif; ?>
    </div>
<?php endif; ?>
</div>
<?php endforeach; ?>
