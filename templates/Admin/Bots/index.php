<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\Cake\Datasource\EntityInterface> $bots
 * @var array{name: string, token: string}|null $newToken
 * @var string $apiUrl
 */
$this->assign('title', 'Bots');
$csrf = '<input type="hidden" name="_csrfToken" value="' . h($this->getRequest()->getAttribute('csrfToken')) . '">';
?>
<h1 class="h3 mb-3">Bots</h1>
<p class="text-body-secondary">Agents (a content agent, a triage bot…) use the agent API at <code><?= h($apiUrl) ?></code> with a token. They can create changesets and change what is in them, never publish.</p>
<?php if ($newToken) : ?>
<div class="alert alert-warning">
    <p class="mb-1">Token for <strong><?= h($newToken['name']) ?></strong>. Copy it now; it won't be shown again.</p>
    <code class="user-select-all fs-6"><?= h($newToken['token']) ?></code>
</div>
<?php endif; ?>
<div class="table-responsive mb-4">
<table class="table align-middle">
    <thead><tr><th>Bot</th><th>Token</th><th>Last used</th><th></th></tr></thead>
    <tbody>
<?php foreach ($bots as $bot) : ?>
        <tr>
            <td><strong><?= h($bot->get('name')) ?></strong><?= $bot->get('revoked') ? ' <span class="badge text-bg-danger">revoked</span>' : '' ?></td>
            <td><code><?= h($bot->get('token_hint')) ?>…</code></td>
            <td><small><?= h($bot->get('last_used')?->format('Y-m-d H:i') ?? 'never') ?><?= $bot->get('last_ip') ? ' from ' . h($bot->get('last_ip')) : '' ?></small></td>
            <td class="d-flex gap-1">
                <form method="post" action="/admin/bots/<?= (int)$bot->get('id') ?>/rotate" onsubmit="return confirm('Make a new token? The current one stops working.')"><?= $csrf ?><button class="btn btn-sm btn-outline-secondary">New token</button></form>
<?php if (!$bot->get('revoked')) : ?>
                <form method="post" action="/admin/bots/<?= (int)$bot->get('id') ?>/revoke" onsubmit="return confirm('Revoke this token now?')"><?= $csrf ?><button class="btn btn-sm btn-outline-danger">Revoke</button></form>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div>
<form method="post" action="/admin/bots/add" class="card card-body d-flex flex-row gap-2 align-items-end" style="max-width: 32rem">
    <?= $csrf ?>
    <div class="flex-grow-1"><label class="form-label" for="name">New bot</label><input class="form-control" id="name" name="name" placeholder="content-agent" required pattern="[a-z0-9]+(-[a-z0-9]+)*"></div>
    <button class="btn btn-primary">Create</button>
</form>
<p class="mt-3"><a href="/admin/audit">Audit log</a></p>
