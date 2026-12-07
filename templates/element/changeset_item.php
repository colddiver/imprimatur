<?php
/**
 * A changeset in a list: its title, "working in it" when it is the current one, a bot's mark and
 * when it last changed (or was published).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Changeset $changeset
 * @var \App\Model\Entity\Changeset|null $currentChangeset
 * @var string|null $date Which date to show: modified (default) or published.
 */
$date ??= 'modified';
$current = isset($currentChangeset) && $currentChangeset && $currentChangeset->get('id') === $changeset->get('id');
?>
<a href="/admin/changesets/<?= (int)$changeset->get('id') ?>" class="list-group-item list-group-item-action d-flex gap-2 align-items-center">
    <span class="me-auto text-truncate"><?= h($changeset->get('title')) ?></span>
<?php if ($current) : ?>
    <span class="badge rounded-pill text-bg-primary">working in it</span>
<?php endif; ?>
<?php if ($changeset->get('author_kind') === 'bot') : ?>
    <span class="badge rounded-pill bg-secondary-subtle text-secondary-emphasis"><i class="bi bi-robot" aria-hidden="true"></i> bot</span>
<?php endif; ?>
    <small class="text-body-secondary text-nowrap"><?= h($changeset->get($date)?->format('Y-m-d H:i')) ?></small>
</a>
