<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $errors
 * @var array<string, mixed> $data
 */
$this->assign('title', 'First admin account');
$error = function (string $field) use ($errors): string {
    $messages = [];
    foreach ((array)($errors[$field] ?? []) as $message) {
        $messages[] = is_array($message) ? implode(', ', $message) : $message;
    }

    return $messages ? '<div class="invalid-feedback d-block">' . h(implode(' ', $messages)) . '</div>' : '';
};
?>
<div class="card mx-auto" style="max-width: 28rem">
    <div class="card-body">
        <h1 class="h4">Create the first admin</h1>
        <p class="text-body-secondary">This link works once. After signing in you will scan a QR code with an authenticator app; every sign-in needs its code.</p>
        <?= $error('token') ?>
        <form method="post">
            <input type="hidden" name="_csrfToken" value="<?= h($this->getRequest()->getAttribute('csrfToken')) ?>">
            <div class="mb-3"><label class="form-label" for="username">Username</label><input class="form-control" id="username" name="username" value="<?= h((string)($data['username'] ?? '')) ?>" required autocomplete="username"><?= $error('username') ?></div>
            <div class="mb-3"><label class="form-label" for="email">Email</label><input class="form-control" type="email" id="email" name="email" value="<?= h((string)($data['email'] ?? '')) ?>" required><?= $error('email') ?></div>
            <div class="mb-3"><label class="form-label" for="password">Password (12 characters or more)</label><input class="form-control" type="password" id="password" name="password" required minlength="12" autocomplete="new-password"><?= $error('password') ?></div>
            <div class="mb-3"><label class="form-label" for="password_confirm">Password again</label><input class="form-control" type="password" id="password_confirm" name="password_confirm" required autocomplete="new-password"><?= $error('password_confirm') ?></div>
            <button class="btn btn-primary w-100" type="submit">Create the account</button>
        </form>
    </div>
</div>
