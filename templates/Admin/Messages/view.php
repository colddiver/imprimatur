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
<?php
$this->assign('heading', h($subject));
$this->start('actions');
?>
    <form method="post" action="/admin/messages/<?= $id ?>/handle"><?= $csrf ?><button class="btn btn-primary"><i class="bi bi-<?= $message->get('handled') ? 'arrow-counterclockwise' : 'check2' ?>" aria-hidden="true"></i> <?= $message->get('handled') ? 'Mark as new again' : 'Mark as handled' ?></button></form>
    <form method="post" action="/admin/messages/<?= $id ?>/delete" onsubmit="return confirm('Delete this message now? It can\'t be undone.')"><?= $csrf ?><button class="btn btn-outline-danger"><i class="bi bi-trash" aria-hidden="true"></i> Delete</button></form>
<?php $this->end(); ?>
<div class="card card-outline card-primary" style="max-width: 48rem">
<div class="card-header">
<dl class="row mb-0">
    <dt class="col-sm-3">From</dt>
    <dd class="col-sm-9"><?= h((string)($message->get('name') ?? '(no name)')) ?> &lt;<a href="mailto:<?= h(rawurlencode((string)$message->get('email'))) ?>"><?= h((string)$message->get('email')) ?></a>&gt;</dd>
    <dt class="col-sm-3">Received</dt>
    <dd class="col-sm-9"><?= h($message->get('created')?->format('Y-m-d H:i')) ?> UTC, deleted <?= h($message->get('created')?->addDays($retentionDays)->format('Y-m-d')) ?></dd>
<?php if ($message->get('handled')) : ?>
    <dt class="col-sm-3">Handled</dt>
    <dd class="col-sm-9"><?= h($message->get('handled')->format('Y-m-d H:i')) ?> UTC</dd>
<?php endif; ?>
</dl>
</div>
<div class="card-body" style="white-space: pre-wrap; overflow-wrap: anywhere"><?= h((string)$message->get('message')) ?></div>
</div>
<p class="form-text mt-3" style="max-width: 48rem">The address is what the sender typed; it hasn't been verified. Before acting on a privacy request (access, correction, deletion), confirm it comes from the person concerned by writing to that address.</p>
