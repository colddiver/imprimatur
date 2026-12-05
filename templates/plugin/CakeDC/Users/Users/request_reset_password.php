<?php
/**
 * "Forgot your password?" (overrides CakeDC/Users' template with the admin's look). Shown only
 * when outgoing mail is configured.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $user
 */
$this->assign('title', 'Reset your password');
?>
<div class="card mx-auto mt-5" style="max-width: 24rem">
    <div class="card-body">
        <h1 class="h4 mb-3">Reset your password</h1>
        <?= $this->Flash->render('auth') ?>
        <p class="text-body-secondary small">We'll email a link to the address on your account. It works once, for an hour. You'll still need your authenticator app to sign in.</p>
        <?= $this->Form->create($user, ['url' => '/admin/password/forgot']) ?>
        <?= $this->Form->control('reference', ['label' => 'Username or email', 'required' => true, 'autofocus' => true, 'autocomplete' => 'username']) ?>
        <button class="btn btn-primary w-100" type="submit">Email me a link</button>
        <?= $this->Form->end() ?>
        <p class="small mt-3 mb-0"><a href="/admin/login">Back to sign in</a></p>
    </div>
</div>
