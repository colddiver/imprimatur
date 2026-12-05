<?php
/**
 * A link styled as a button. `disabled` (an app not released yet) shows it greyed out with a
 * "Coming soon" badge: not a link, not focusable, announced as unavailable.
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var array<string, mixed> $attributes href, variant, disabled
 */
$variant = $attributes['variant'] ?? 'primary';
$class = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'outline' => 'btn-outline-primary'][$variant] ?? 'btn-primary';
$href = $attributes['href'] ?? null;
$disabled = ($attributes['disabled'] ?? false) === true;
?>
<?php if ($disabled) : ?>
<p class="my-3"><span class="btn btn-lg <?= $class ?> btn-unavailable" role="link" aria-disabled="true"><?= h((string)$label) ?> <span class="badge btn-badge">Coming soon</span></span></p>
<?php elseif ($href) : ?>
<p class="my-3"><a class="btn btn-lg <?= $class ?>" href="<?= h($href) ?>"><?= h((string)$label) ?></a></p>
<?php endif; ?>
