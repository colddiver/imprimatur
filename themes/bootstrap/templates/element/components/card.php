<?php
/**
 * One card inside "cards". `image-style=icon` shows the image as a small square icon (app
 * icons); `cover` (the default) as a photo across the top.
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var array<string, mixed> $attributes image, href, image-style
 * @var string $html
 */
$image = $attributes['image'] ?? null;
$href = $attributes['href'] ?? null;
$icon = ($attributes['image-style'] ?? 'cover') === 'icon';
?>
<div class="card h-100 content-card<?= $icon ? ' card-with-icon' : '' ?><?= $href ? ' card-linked' : '' ?>">
<?php if ($image && !$icon) : ?>
    <?= $this->element('image', ['image' => ['inline' => true] + $image, 'class' => 'card-img-top', 'sizes' => '(min-width: 992px) 33vw, 100vw']) ?>
<?php endif; ?>
    <div class="card-body">
<?php if ($image && $icon) : ?>
        <?= $this->element('image', ['image' => ['inline' => true] + $image, 'class' => 'card-icon', 'sizes' => '80px']) ?>
<?php endif; ?>
<?php if ($label) : ?>
        <h3 class="h5 card-title">
<?php if ($href) : ?>
            <a class="stretched-link" href="<?= h($href) ?>"><?= h($label) ?></a>
<?php else : ?>
            <?= h($label) ?>
<?php endif; ?>
        </h3>
<?php endif; ?>
        <div class="card-text"><?= $html ?></div>
    </div>
</div>
