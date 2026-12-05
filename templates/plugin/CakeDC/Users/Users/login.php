<?php
/**
 * Sign-in form (overrides CakeDC/Users' template with the admin's look).
 *
 * @var \App\View\AppView $this
 */
$this->assign('title', 'Sign in');
?>
<div class="card mx-auto mt-5" style="max-width: 24rem">
    <div class="card-body">
        <h1 class="h4 mb-3">Imprimatur</h1>
        <?= $this->Flash->render('auth') ?>
        <?= $this->Form->create(null, ['url' => '/admin/login']) ?>
        <?= $this->Form->control('username', ['label' => 'Username or email', 'required' => true, 'autofocus' => true, 'autocomplete' => 'username']) ?>
        <?= $this->Form->control('password', ['label' => 'Password', 'required' => true, 'autocomplete' => 'current-password']) ?>
        <button class="btn btn-primary w-100" type="submit">Sign in</button>
        <?= $this->Form->end() ?>
<?php if (\Cake\Core\Configure::read('Imprimatur.mail.enabled')) : ?>
        <p class="small mt-3 mb-0"><a href="/admin/password/forgot">Forgot your password?</a></p>
<?php else : ?>
        <p class="small text-body-secondary mt-3 mb-0">Forgot your password? Ask an admin to reset it.</p>
<?php endif; ?>
    </div>
</div>
