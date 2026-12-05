<?php
/**
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var array<string, mixed> $attributes variant
 * @var string $html
 * @var string $themeUrl
 */
$variant = $attributes['variant'] ?? 'info';
[$bootstrap, $icon] = [
    'info' => ['info', 'info-circle-fill'],
    'tip' => ['success', 'lightbulb-fill'],
    'warning' => ['warning', 'exclamation-triangle-fill'],
    'danger' => ['danger', 'x-octagon-fill'],
][$variant] ?? ['info', 'info-circle-fill'];
?>
<aside class="callout alert alert-<?= $bootstrap ?> my-4 d-flex gap-3" role="note">
    <svg class="callout-icon flex-shrink-0" width="20" height="20" aria-hidden="true" focusable="false"><use href="<?= h($themeUrl) ?>icons.svg#<?= $icon ?>"></use></svg>
    <div class="callout-body">
<?php if ($label) : ?>
        <p class="alert-heading fw-semibold mb-1"><?= h($label) ?></p>
<?php endif; ?>
        <?= $html ?>
    </div>
</aside>
