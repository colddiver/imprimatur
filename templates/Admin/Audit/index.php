<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\Cake\Datasource\EntityInterface> $entries
 * @var array<int, string> $bots
 * @var array<string, string> $people
 */
$this->assign('title', 'Audit log');
?>
<div class="card"><div class="table-responsive">
<table class="table table-sm table-striped mb-0">
    <thead><tr><th>When</th><th>Who</th><th>What</th><th>Changeset</th><th>From</th></tr></thead>
    <tbody>
<?php foreach ($entries as $entry) :
    $kind = (string)$entry->get('actor_kind');
    $who = match ($kind) {
        'bot' => 'bot ' . ($bots[(int)$entry->get('actor_id')] ?? $entry->get('actor_id')),
        'user' => $people[(string)$entry->get('actor_id')] ?? (string)$entry->get('actor_id'),
        default => $kind,
    };
    ?>
        <tr>
            <td><small><?= h($entry->get('created')?->format('Y-m-d H:i:s')) ?></small></td>
            <td><?= h($who) ?></td>
            <td><code><?= h($entry->get('action')) ?></code></td>
            <td><?= $entry->get('changeset_id') ? '<a href="/admin/changesets/' . (int)$entry->get('changeset_id') . '">' . (int)$entry->get('changeset_id') . '</a>' : '' ?></td>
            <td><small><?= h((string)$entry->get('ip')) ?></small></td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div></div>
