<?php
/**
 * New password: after an emailed reset link (in the sign-in card), or one's own while signed in
 * (in a card of its own). Overrides CakeDC/Users' template with the admin's look.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $user
 * @var bool $validatePassword
 */
$this->assign('title', $validatePassword ? 'Change your password' : 'Choose a new password');
$signedIn = $this->getRequest()->getAttribute('identity') !== null;
?>
<?php if ($signedIn) : ?>
<div class="card card-outline card-primary" style="max-width: 28rem"><div class="card-body">
<?php else : ?>
<h1 class="login-box-msg h6 fw-normal">Choose a new password</h1>
<?php endif; ?>
<?= $this->Flash->render('auth') ?>
<?= $this->Form->create($user, ['url' => '/admin/password']) ?>
<?php if ($validatePassword) : ?>
<?= $this->Form->control('current_password', ['type' => 'password', 'required' => true, 'label' => 'Current password', 'autocomplete' => 'current-password']) ?>
<?php endif; ?>
<?= $this->Form->control('password', ['type' => 'password', 'required' => true, 'label' => 'New password (12+ characters)', 'minlength' => 12, 'autocomplete' => 'new-password']) ?>
<?= $this->Form->control('password_confirm', ['type' => 'password', 'required' => true, 'label' => 'New password again', 'autocomplete' => 'new-password']) ?>
<button class="btn btn-primary w-100" type="submit">Save</button>
<?= $this->Form->end() ?>
<?php if ($signedIn) : ?>
</div></div>
<?php endif; ?>
