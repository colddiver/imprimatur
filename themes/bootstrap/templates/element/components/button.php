<?php
/**
 * A link styled as a button. `disabled` (an app not released yet) shows it greyed out with a
 * "Coming soon" badge: not a link, not focusable, announced as unavailable.
 *
 * With `image`, the link is that image from the media library, as it is (a store's official
 * badge), and the label is its accessible name. Its size and the clear space around it are in
 * theme.css. A disabled button never shows it.
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var array<string, mixed> $attributes href, variant, disabled, image (image data)
 */
$variant = $attributes['variant'] ?? 'primary';
$class = ['primary' => 'btn-primary', 'secondary' => 'btn-secondary', 'outline' => 'btn-outline-primary'][$variant] ?? 'btn-primary';
$href = $attributes['href'] ?? null;
$image = $attributes['image'] ?? null;
$disabled = ($attributes['disabled'] ?? false) === true;
?>
<?php if ($disabled) : ?>
<p class="my-3"><span class="btn btn-lg <?= $class ?> btn-unavailable" role="link" aria-disabled="true"><?= h((string)$label) ?> <span class="badge btn-badge"><?= h(__d('bootstrap_theme', 'Coming soon')) ?></span></span></p>
<?php elseif ($href && $image) : ?>
<p class="my-3"><a class="btn-image" href="<?= h($href) ?>"><?= $this->element('image', ['image' => ['inline' => true, 'alt' => (string)$label] + $image, 'eager' => true, 'sizes' => '160px']) ?></a></p>
<?php elseif ($href) : ?>
<p class="my-3"><a class="btn btn-lg <?= $class ?>" href="<?= h($href) ?>"><?= h((string)$label) ?></a></p>
<?php endif; ?>
