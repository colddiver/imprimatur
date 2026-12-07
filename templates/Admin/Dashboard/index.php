<?php
/**
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\Changeset> $inReview
 * @var list<\App\Model\Entity\Changeset> $open
 * @var int $openCount
 * @var list<\App\Model\Entity\Changeset> $published
 * @var int $pageCount
 * @var list<\Cake\Datasource\EntityInterface> $messages Unhandled, for admins.
 * @var array{review: int, pages: int, messages: int, payments: int} $badges
 * @var array<string, mixed> $currentUser
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 */
$this->assign('title', 'Dashboard');
$admin = ($currentUser['role'] ?? null) === 'admin';
$this->start('actions');
echo $this->element('new_changeset');
$this->end();
$tiles = [
    ['Waiting for review', $badges['review'], 'layers', 'text-bg-warning', '/admin/changesets'],
    ['Open changesets', $openCount, 'pencil-square', 'text-bg-primary', '/admin/changesets'],
    $admin
        ? ['Messages to handle', $badges['messages'], 'envelope', 'text-bg-danger', '/admin/messages']
        : ['Pages edited in your changeset', $badges['pages'], 'file-earmark-text', 'text-bg-info', '/admin/pages'],
    ['Pages live', $pageCount, 'globe2', 'text-bg-success', '/admin/pages'],
];
?>
<div class="row g-3 mb-4">
<?php foreach ($tiles as [$label, $value, $icon, $color, $url]) : ?>
    <div class="col-12 col-sm-6 col-xl-3">
        <a class="info-box shadow-sm mb-0 h-100" href="<?= h($url) ?>">
            <span class="info-box-icon <?= h($color) ?> shadow-sm"><i class="bi bi-<?= h($icon) ?>" aria-hidden="true"></i></span>
            <span class="info-box-content">
                <span class="info-box-text"><?= h($label) ?></span>
                <span class="info-box-number fs-4"><?= (int)$value ?></span>
            </span>
        </a>
    </div>
<?php endforeach; ?>
</div>

<div class="row g-4">
    <div class="col-lg-7 d-flex flex-column gap-4">
        <section class="card card-outline card-warning mb-0">
            <div class="card-header d-flex align-items-center">
                <h2 class="card-title h6 mb-0">Ready for review <?= $badges['review'] ? '<span class="badge rounded-pill text-bg-warning ms-1">' . $badges['review'] . '</span>' : '' ?></h2>
                <a class="ms-auto small" href="/admin/changesets">All changesets</a>
            </div>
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
            <div class="card-header d-flex align-items-center">
                <h2 class="card-title h6 mb-0">Open changesets</h2>
<?php if ($openCount > count($open)) : ?>
                <a class="ms-auto small" href="/admin/changesets">All <?= $openCount ?></a>
<?php endif; ?>
            </div>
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
    <div class="col-lg-5 d-flex flex-column gap-4">
<?php if ($admin) : ?>
        <section class="card card-outline card-danger mb-0">
            <div class="card-header d-flex align-items-center">
                <h2 class="card-title h6 mb-0">Messages to handle <?= $badges['messages'] ? '<span class="badge rounded-pill text-bg-danger ms-1">' . $badges['messages'] . '</span>' : '' ?></h2>
                <a class="ms-auto small" href="/admin/messages">All messages</a>
            </div>
            <div class="list-group list-group-flush">
<?php foreach ($messages as $message) : ?>
                <a href="/admin/messages/<?= (int)$message->get('id') ?>" class="list-group-item list-group-item-action">
                    <span class="d-flex gap-2 align-items-center">
                        <strong class="text-truncate"><?= h((string)($message->get('name') ?: $message->get('email'))) ?></strong>
<?php if ($message->get('subject') === 'privacy') : ?>
                        <span class="badge rounded-pill text-bg-warning">Privacy</span>
<?php endif; ?>
                        <small class="ms-auto text-body-secondary text-nowrap"><?= h($message->get('created')?->format('Y-m-d H:i')) ?></small>
                    </span>
                    <span class="d-block small text-body-secondary text-truncate"><?= h(mb_strimwidth((string)$message->get('message'), 0, 140, '…')) ?></span>
                </a>
<?php endforeach; ?>
<?php if (!$messages) : ?>
                <div class="list-group-item text-body-secondary">Nothing to handle.</div>
<?php endif; ?>
            </div>
        </section>
<?php endif; ?>
        <section class="card card-outline card-success mb-0">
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
