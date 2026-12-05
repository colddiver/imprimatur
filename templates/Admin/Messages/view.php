<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $message
 * @var array<string, string> $subjects
 * @var int $retentionDays
 */
$this->assign('title', 'Message');
$csrf = '<input type="hidden" name="_csrfToken" value="' . h($this->getRequest()->getAttribute('csrfToken')) . '">';
$id = (int)$message->get('id');
$subject = $subjects[(string)$message->get('subject')] ?? (string)$message->get('subject');
?>
<p><a href="/admin/messages">← Messages</a></p>
<h1 class="h3 mb-3"><?= h($subject) ?></h1>
<dl class="row" style="max-width: 48rem">
    <dt class="col-sm-3">From</dt>
    <dd class="col-sm-9"><?= h((string)($message->get('name') ?? '(no name)')) ?> &lt;<a href="mailto:<?= h(rawurlencode((string)$message->get('email'))) ?>"><?= h((string)$message->get('email')) ?></a>&gt;</dd>
    <dt class="col-sm-3">Received</dt>
    <dd class="col-sm-9"><?= h($message->get('created')?->format('Y-m-d H:i')) ?> UTC, deleted <?= h($message->get('created')?->addDays($retentionDays)->format('Y-m-d')) ?></dd>
<?php if ($message->get('handled')) : ?>
    <dt class="col-sm-3">Handled</dt>
    <dd class="col-sm-9"><?= h($message->get('handled')->format('Y-m-d H:i')) ?> UTC</dd>
<?php endif; ?>
</dl>
<div class="card card-body mb-3" style="max-width: 48rem; white-space: pre-wrap; overflow-wrap: anywhere"><?= h((string)$message->get('message')) ?></div>
<p class="form-text" style="max-width: 48rem">The address is what the sender typed; it hasn't been verified. Before acting on a privacy request (access, correction, deletion), confirm it comes from the person concerned by writing to that address.</p>
<div class="d-flex gap-2">
    <form method="post" action="/admin/messages/<?= $id ?>/handle"><?= $csrf ?><button class="btn btn-primary"><?= $message->get('handled') ? 'Mark as new again' : 'Mark as handled' ?></button></form>
    <form method="post" action="/admin/messages/<?= $id ?>/delete" onsubmit="return confirm('Delete this message now? It can\'t be undone.')"><?= $csrf ?><button class="btn btn-outline-danger">Delete</button></form>
</div>
