<?php
/**
 * A client error on the public site (404, 405, 429…), rendered by CakePHP's exception renderer.
 * Never the exception's own message: it is written for developers, and can say more than a
 * visitor should read.
 *
 * @var \App\View\AppView $this
 * @var int $code
 */
$this->setLayout('error');
[$heading, $text] = match ((int)$code) {
    403 => [__d('bootstrap_theme', 'Not allowed'), __d('bootstrap_theme', 'You can\'t open this page.')],
    404 => [__d('bootstrap_theme', 'Page not found'), __d('bootstrap_theme', 'This page doesn\'t exist, or it has moved.')],
    405 => [__d('bootstrap_theme', 'Not allowed'), __d('bootstrap_theme', 'This address can\'t be used this way.')],
    429 => [__d('bootstrap_theme', 'Too many requests'), __d('bootstrap_theme', 'Please wait a moment, then try again.')],
    default => [__d('bootstrap_theme', 'Something went wrong'), __d('bootstrap_theme', 'The request couldn\'t be handled. Please go back and try again.')],
};
$this->assign('title', $heading);
echo $this->element('error_message', ['heading' => $heading, 'text' => $text, 'code' => (int)$code]);
