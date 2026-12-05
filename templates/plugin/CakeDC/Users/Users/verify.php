<?php
/**
 * The TOTP step after the password (overrides CakeDC/Users' template). On the first sign-in
 * it shows the QR code to add the account to an authenticator app.
 *
 * @var \App\View\AppView $this
 * @var string|null $secretDataUri
 */
$this->assign('title', 'Verification code');
?>
<div class="card mx-auto mt-5" style="max-width: 24rem">
    <div class="card-body">
        <h1 class="h4 mb-3">Verification code</h1>
        <?= $this->Flash->render('auth') ?>
<?php if (!empty($secretDataUri)) : ?>
        <p>Scan this code with your authenticator app (1Password, Google Authenticator, Authy…), then enter the 6-digit code it shows.</p>
        <p class="text-center"><img src="<?= h($secretDataUri) ?>" alt="QR code for your authenticator app" width="200" height="200" class="bg-white p-2 rounded"></p>
<?php else : ?>
        <p>Enter the 6-digit code from your authenticator app.</p>
<?php endif; ?>
        <?= $this->Form->create() ?>
        <?= $this->Form->control('code', ['label' => 'Code', 'required' => true, 'autofocus' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'pattern' => '[0-9]{6}']) ?>
        <button class="btn btn-primary w-100" type="submit">Verify</button>
        <?= $this->Form->end() ?>
    </div>
</div>
