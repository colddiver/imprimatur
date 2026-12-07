<?php
/**
 * @var \App\View\AppView $this
 * @var iterable<\Cake\Datasource\EntityInterface> $people
 * @var list<string> $roles
 * @var array<string, mixed> $currentUser
 */
$this->assign('title', 'People');
$csrf = '<input type="hidden" name="_csrfToken" value="' . h($this->getRequest()->getAttribute('csrfToken')) . '">';
?>
<?php $this->assign('subtitle', 'Editors write drafts, publishers also publish and revert, admins also manage people, bots, imports and settings.'); ?>
<div class="card mb-4"><div class="table-responsive">
<table class="table align-middle mb-0">
    <thead><tr><th>Account</th><th>Role</th><th>Status</th><th>Last sign-in</th><th></th></tr></thead>
    <tbody>
<?php foreach ($people as $person) :
    $id = (string)$person->get('id');
    $me = $id === (string)$currentUser['id'];
    ?>
        <tr>
            <td><strong><?= h($person->get('username')) ?></strong><?= $me ? ' <span class="badge rounded-pill text-bg-primary">you</span>' : '' ?><br><small class="text-body-secondary"><?= h($person->get('email')) ?></small></td>
            <td>
<?php if ($me) : ?>
                <?= h($person->get('role')) ?>
<?php else : ?>
                <form method="post" action="/admin/people/<?= h($id) ?>/update" class="d-flex gap-1"><?= $csrf ?><input type="hidden" name="do" value="role">
                    <select class="form-select form-select-sm" name="role">
<?php foreach ($roles as $role) : ?>
                        <option<?= $person->get('role') === $role ? ' selected' : '' ?>><?= h($role) ?></option>
<?php endforeach; ?>
                    </select><button class="btn btn-sm btn-outline-primary">Set</button>
                </form>
<?php endif; ?>
            </td>
            <td><?= $person->get('active') ? 'active' : '<span class="text-danger">deactivated</span>' ?><?= $person->get('secret_verified') ? '' : '<br><small class="text-body-secondary">authenticator not set up</small>' ?>
<?php if (\App\Service\PeopleService::isLocked($person)) : ?>
                <br><span class="badge text-bg-warning">locked: too many wrong passwords</span>
                <form method="post" action="/admin/people/<?= h($id) ?>/update" class="d-inline"><?= $csrf ?><input type="hidden" name="do" value="unlock"><button class="btn btn-sm btn-link p-0 align-baseline">Unlock</button></form>
<?php endif; ?>
            </td>
            <td><small><?= h($person->get('last_login')?->format('Y-m-d H:i') ?? 'never') ?></small></td>
            <td>
<?php if (!$me) : ?>
                <div class="d-flex flex-wrap gap-1">
                    <form method="post" action="/admin/people/<?= h($id) ?>/update" class="d-flex gap-1"><?= $csrf ?><input type="hidden" name="do" value="password">
                        <input class="form-control form-control-sm" type="password" name="password" placeholder="New password" minlength="12" autocomplete="new-password"><button class="btn btn-sm btn-outline-secondary">Set</button>
                    </form>
                    <form method="post" action="/admin/people/<?= h($id) ?>/update" onsubmit="return confirm('Their next sign-in will show a new QR code. Continue?')"><?= $csrf ?><input type="hidden" name="do" value="totp"><button class="btn btn-sm btn-outline-secondary">Reset authenticator</button></form>
                    <form method="post" action="/admin/people/<?= h($id) ?>/update"><?= $csrf ?><input type="hidden" name="do" value="<?= $person->get('active') ? 'deactivate' : 'activate' ?>"><button class="btn btn-sm btn-outline-<?= $person->get('active') ? 'danger' : 'success' ?>"><?= $person->get('active') ? 'Deactivate' : 'Activate' ?></button></form>
                </div>
<?php endif; ?>
            </td>
        </tr>
<?php endforeach; ?>
    </tbody>
</table>
</div></div>
<form method="post" action="/admin/people/add" class="card card-outline card-primary" style="max-width: 40rem">
    <div class="card-header"><h2 class="card-title h6 mb-0"><i class="bi bi-person-plus me-1" aria-hidden="true"></i> New account</h2></div>
    <div class="card-body d-flex flex-column">
    <?= $csrf ?>
    <div class="row g-2">
        <div class="col-md-6"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" required></div>
        <div class="col-md-6"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" required></div>
        <div class="col-md-6"><label class="form-label" for="password">Password (12+ characters)</label><input class="form-control" type="password" id="password" name="password" required minlength="12" autocomplete="new-password"></div>
        <div class="col-md-6"><label class="form-label" for="role">Role</label><select class="form-select" id="role" name="role"><?php foreach ($roles as $role) : ?><option><?= h($role) ?></option><?php endforeach; ?></select></div>
    </div>
    <button class="btn btn-primary mt-3 align-self-start">Create</button>
    </div>
</form>
