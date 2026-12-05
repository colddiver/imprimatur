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
<h1 class="h3 mb-3">Messages</h1>
<p class="text-body-secondary">Sent through the site's contact form. Each is deleted <?= $retentionDays ?> days after it arrived, handled or not (Settings).</p>
<ul class="nav nav-pills mb-3">
    <li class="nav-item"><a class="nav-link<?= $show === 'new' ? ' active" aria-current="page' : '' ?>" href="/admin/messages">To handle</a></li>
    <li class="nav-item"><a class="nav-link<?= $show === 'all' ? ' active" aria-current="page' : '' ?>" href="/admin/messages?show=all">All</a></li>
</ul>
<?php $count = 0; ?>
<div class="table-responsive">
<table class="table align-middle">
    <thead><tr><th>Received</th><th>From</th><th>Subject</th><th>Message</th><th></th></tr></thead>
    <tbody>
<?php foreach ($messages as $message) :
    $count++;
    $id = (int)$message->get('id');
    ?>
        <tr>
            <td><small><?= h($message->get('created')?->format('Y-m-d H:i')) ?></small></td>
            <td><?= h((string)($message->get('name') ?? '')) ?> <small class="text-body-secondary"><?= h((string)$message->get('email')) ?></small></td>
            <td><?= $message->get('subject') === 'privacy' ? '<span class="badge text-bg-warning">Privacy</span>' : '<span class="badge text-bg-secondary">General</span>' ?></td>
            <td><a href="/admin/messages/<?= $id ?>"><?= h(mb_strimwidth((string)$message->get('message'), 0, 80, '…')) ?></a></td>
            <td><?= $message->get('handled') ? '<span class="badge text-bg-success">handled</span>' : '' ?></td>
        </tr>
<?php endforeach; ?>
<?php if ($count === 0) : ?>
        <tr><td colspan="5" class="text-body-secondary"><?= $show === 'new' ? 'Nothing to handle.' : 'No messages.' ?></td></tr>
<?php endif; ?>
    </tbody>
</table>
</div>
