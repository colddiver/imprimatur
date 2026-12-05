<?php
/**
 * New password: after an emailed reset link, or one's own while signed in (overrides
 * CakeDC/Users' template with the admin's look).
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $user
 * @var bool $validatePassword
 */
$this->assign('title', 'Change password');
?>
<div class="card mx-auto mt-5" style="max-width: 24rem">
    <div class="card-body">
        <h1 class="h4 mb-3"><?= $validatePassword ? 'Change your password' : 'Choose a new password' ?></h1>
        <?= $this->Flash->render('auth') ?>
        <?= $this->Form->create($user, ['url' => '/admin/password']) ?>
<?php if ($validatePassword) : ?>
        <?= $this->Form->control('current_password', ['type' => 'password', 'required' => true, 'label' => 'Current password', 'autocomplete' => 'current-password']) ?>
<?php endif; ?>
        <?= $this->Form->control('password', ['type' => 'password', 'required' => true, 'label' => 'New password (12+ characters)', 'minlength' => 12, 'autocomplete' => 'new-password']) ?>
        <?= $this->Form->control('password_confirm', ['type' => 'password', 'required' => true, 'label' => 'New password again', 'autocomplete' => 'new-password']) ?>
        <button class="btn btn-primary w-100" type="submit">Save</button>
        <?= $this->Form->end() ?>
    </div>
</div>
