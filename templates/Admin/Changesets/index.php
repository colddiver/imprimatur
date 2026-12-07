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
$this->assign('subtitle', h(sprintf('%d page(s) live. Edits to pages, menus and media go into a changeset; nothing is live until it is published.', $pageCount)));
$this->start('actions');
echo $this->element('new_changeset');
$this->end();
$inReview = $inReview->toList();
$open = $open->toList();
$published = $published->toList();
?>
<div class="row g-4">
    <div class="col-lg-6 d-flex flex-column gap-4">
        <section class="card card-outline card-warning mb-0">
            <div class="card-header"><h2 class="card-title h6 mb-0">Ready for review <?= $inReview ? '<span class="badge rounded-pill text-bg-warning ms-1">' . count($inReview) . '</span>' : '' ?></h2></div>
            <div class="list-group list-group-flush">
<?php foreach ($inReview as $cs) : ?>
                <?= $this->element('changeset_item', ['changeset' => $cs]) ?>
<?php endforeach; ?>
<?php if (!$inReview) : ?>
                <div class="list-group-item text-body-secondary">Nothing waiting.</div>
<?php endif; ?>
            </div>
        </section>
        <section class="card card-outline card-primary mb-0">
            <div class="card-header"><h2 class="card-title h6 mb-0">Open</h2></div>
            <div class="list-group list-group-flush">
<?php foreach ($open as $cs) : ?>
                <?= $this->element('changeset_item', ['changeset' => $cs]) ?>
<?php endforeach; ?>
<?php if (!$open) : ?>
                <div class="list-group-item text-body-secondary">No open changesets.</div>
<?php endif; ?>
            </div>
        </section>
    </div>
    <div class="col-lg-6">
        <section class="card card-outline card-success">
            <div class="card-header"><h2 class="card-title h6 mb-0">Recently published</h2></div>
            <div class="list-group list-group-flush">
<?php foreach ($published as $cs) : ?>
                <?= $this->element('changeset_item', ['changeset' => $cs, 'date' => 'published']) ?>
<?php endforeach; ?>
<?php if (!$published) : ?>
                <div class="list-group-item text-body-secondary">Nothing published yet.</div>
<?php endif; ?>
            </div>
        </section>
    </div>
</div>
