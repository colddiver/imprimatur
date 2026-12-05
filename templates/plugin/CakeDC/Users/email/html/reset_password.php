<?php
/**
 * Password reset email (HTML). The link is built from ADMIN_URL, never from the request.
 *
 * @var \App\View\AppView $this
 * @var string $username
 * @var string $token
 */
$link = rtrim((string)\Cake\Core\Configure::read('Imprimatur.adminUrl'), '/') . '/admin/password/reset/' . $token;
?>
<p>Hello <?= h($username) ?>,</p>
<p>Someone asked to reset the password of your Imprimatur account. If it was you, open this link within an hour to choose a new password:</p>
<p><a href="<?= h($link) ?>"><?= h($link) ?></a></p>
<p>You will still need your authenticator app to sign in. If you didn't ask for this, ignore this email: your password stays as it is.</p>
