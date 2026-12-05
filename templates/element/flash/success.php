<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $params
 * @var string $message
 */
echo $this->element('flash/alert', ['message' => $message, 'params' => $params, 'variant' => 'success']);
