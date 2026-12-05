<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\App\Model\Entity\Changeset> $inReview
 * @var iterable<\App\Model\Entity\Changeset> $open
 * @var iterable<\App\Model\Entity\Changeset> $published
 * @var int $pageCount
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 */
$this->assign('title', 'Changesets');
$row = function ($cs) use ($currentChangeset) {
    $current = $currentChangeset && $currentChangeset->get('id') === $cs->get('id');

    return sprintf(
        '<a href="/admin/changesets/%d" class="list-group-item list-group-item-action d-flex justify-content-between align-items-center">'
        . '<span>%s%s</span><small class="text-body-secondary">%s</small></a>',
        $cs->get('id'),
        h($cs->get('title')),
        $current ? ' <span class="badge text-bg-primary">working in it</span>' : '',
        h(($cs->get('author_kind') === 'bot' ? 'bot · ' : '') . $cs->get('modified')?->format('Y-m-d H:i')),
    );
};
?>
<div class="d-flex flex-wrap gap-3 align-items-center mb-4">
    <h1 class="h3 mb-0">Changesets</h1>
    <span class="text-body-secondary"><?= $pageCount ?> page(s) live</span>
    <form class="ms-auto d-flex gap-2" method="post" action="/admin/changesets/add">
        <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
        <input class="form-control" name="title" placeholder="What is this change about?" required maxlength="255">
        <button class="btn btn-primary text-nowrap" type="submit">New changeset</button>
    </form>
</div>

<div class="row g-4">
    <div class="col-lg-6">
        <h2 class="h5">Ready for review</h2>
        <div class="list-group mb-4">
<?php foreach ($inReview as $cs) : ?>
            <?= $row($cs) ?>
<?php endforeach; ?>
<?php if (!count($inReview->toArray())) : ?>
            <div class="list-group-item text-body-secondary">Nothing waiting.</div>
<?php endif; ?>
        </div>
        <h2 class="h5">Open</h2>
        <div class="list-group">
<?php foreach ($open as $cs) : ?>
            <?= $row($cs) ?>
<?php endforeach; ?>
<?php if (!count($open->toArray())) : ?>
            <div class="list-group-item text-body-secondary">No open changesets.</div>
<?php endif; ?>
        </div>
    </div>
    <div class="col-lg-6">
        <h2 class="h5">Recently published</h2>
        <div class="list-group">
<?php foreach ($published as $cs) : ?>
            <a href="/admin/changesets/<?= (int)$cs->get('id') ?>" class="list-group-item list-group-item-action d-flex justify-content-between">
                <span><?= h($cs->get('title')) ?></span>
                <small class="text-body-secondary"><?= h($cs->get('published')?->format('Y-m-d H:i')) ?></small>
            </a>
<?php endforeach; ?>
<?php if (!count($published->toArray())) : ?>
            <div class="list-group-item text-body-secondary">Nothing published yet.</div>
<?php endif; ?>
        </div>
    </div>
</div>
