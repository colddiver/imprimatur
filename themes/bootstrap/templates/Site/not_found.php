<?php
/**
 * @var \App\View\AppView $this
 * @var string $homeUrl
 */
$this->assign('title', __d('bootstrap_theme', 'Page not found'));
echo $this->element('error_message', [
    'heading' => __d('bootstrap_theme', 'Page not found'),
    'text' => __d('bootstrap_theme', 'This page doesn\'t exist, or it has moved.'),
    'code' => 404,
]);
