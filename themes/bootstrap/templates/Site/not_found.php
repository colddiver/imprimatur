<?php
/**
 * @var \App\View\AppView $this
 * @var string $homeUrl
 */
$this->assign('title', 'Page not found');
echo $this->element('error_message', [
    'heading' => 'Page not found',
    'text' => "This page doesn't exist, or it has moved.",
    'code' => 404,
]);
