<?php
/**
 * A flash message set without a type (the login plugin's two-step check uses it, with
 * params.class "error" for a wrong code). The class picks the alert's color.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $params
 * @var string $message
 */
$variant = match ((string)($params['class'] ?? '')) {
    'error' => 'danger',
    'success' => 'success',
    'warning' => 'warning',
    default => 'info',
};
echo $this->element('flash/alert', ['message' => $message, 'params' => $params, 'variant' => $variant]);
