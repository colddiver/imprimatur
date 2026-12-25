<?php
/**
 * A server error on the public site, rendered by CakePHP's exception renderer, and once per
 * publish as the static page nginx serves when PHP doesn't answer.
 *
 * @var \App\View\AppView $this
 * @var int $code
 */
$this->setLayout('error');
$heading = __d('bootstrap_theme', 'Something went wrong on our side');
$this->assign('title', $heading);
echo $this->element('error_message', [
    'heading' => $heading,
    'text' => __d('bootstrap_theme', 'The page couldn\'t be shown right now. Please try again in a few minutes.'),
    'code' => (int)($code ?? 500),
]);
