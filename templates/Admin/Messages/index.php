<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\Cake\Datasource\EntityInterface> $messages
 * @var string $show
 * @var array<string, string> $subjects
 * @var int $retentionDays
 */
$this->assign('title', 'Messages');
?>
<?php $this->assign('subtitle', sprintf('Sent through the site\'s contact form. Each is deleted %d days after it arrived, handled or not (Settings).', $retentionDays)); ?>
<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link<?= $show === 'new' ? ' active" aria-current="page' : '' ?>" href="/admin/messages">To handle</a></li>
    <li class="nav-item"><a class="nav-link<?= $show === 'all' ? ' active" aria-current="page' : '' ?>" href="/admin/messages?show=all">All</a></li>
</ul>
<?php $count = 0; ?>
<div class="card"><div class="table-responsive">
<table class="table table-hover align-middle mb-0">
    <thead><tr><th>Received</th><th>From</th><th>Subject</th><th>Message</th><th></th></tr></thead>
    <tbody>
<?php foreach ($messages as $message) :
    $count++;
    $id = (int)$message->get('id');
    ?>
        <tr>
            <td><small><?= h($message->get('created')?->format('Y-m-d H:i')) ?></small></td>
            <td><?= h((string)($message->get('name') ?? '')) ?> <small class="text-body-secondary"><?= h((string)$message->get('email')) ?></small></td>
            <td><?= $message->get('subject') === 'privacy' ? '<span class="badge rounded-pill text-bg-warning">Privacy</span>' : '<span class="badge rounded-pill text-bg-secondary">General</span>' ?></td>
            <td><a href="/admin/messages/<?= $id ?>"><?= h(mb_strimwidth((string)$message->get('message'), 0, 80, '…')) ?></a></td>
            <td><?= $message->get('handled') ? '<span class="badge rounded-pill text-bg-success">handled</span>' : '<span class="badge rounded-pill text-bg-danger">new</span>' ?></td>
        </tr>
<?php endforeach; ?>
<?php if ($count === 0) : ?>
        <tr><td colspan="5" class="text-body-secondary"><?= $show === 'new' ? 'Nothing to handle.' : 'No messages.' ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div></div>
