<?php
/**
 * The hero. `layout=cover` fills it with the image behind the text (full width on the landing
 * layout); `split` (the default with an image) puts the text beside the image. `icon` (an app
 * icon) shows small with rounded corners, inside the hero above the title.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $attributes image, icon (image data), variant, layout
 * @var string $html
 */
$variant = $attributes['variant'] ?? 'default';
$image = $attributes['image'] ?? null;
$cover = $image && ($attributes['layout'] ?? 'split') === 'cover';
$icon = $attributes['icon'] ?? null;
// 96 px, so 2x screens pick the 192 px variant from the srcset.
$iconHtml = $icon
    ? $this->element('image', ['image' => ['inline' => true] + $icon, 'class' => 'hero-icon', 'eager' => true, 'sizes' => '96px'])
    : '';
?>
<?php if ($cover) : ?>
<section class="hero hero-cover" data-bs-theme="dark">
    <?= $this->element('image', ['image' => ['inline' => true] + $image, 'class' => 'hero-cover-image', 'eager' => true, 'sizes' => '100vw']) ?>
    <div class="container hero-cover-body">
        <div class="hero-text"><?= $iconHtml ?><?= $html ?></div>
    </div>
</section>
<?php else : ?>
<section class="hero hero-<?= h($variant) ?>"<?= $variant === 'dark' ? ' data-bs-theme="dark"' : '' ?>>
    <div class="container">
        <div class="row align-items-center g-4 py-4 py-lg-5">
            <div class="<?= $image ? 'col-lg-6' : 'col-lg-8 mx-auto text-center' ?> hero-text">
                <?= $iconHtml ?><?= $html ?>
            </div>
<?php if ($image) : ?>
            <div class="col-lg-6">
                <?= $this->element('image', ['image' => ['inline' => true] + $image, 'class' => 'hero-image rounded-3 shadow', 'eager' => true, 'sizes' => '(min-width: 992px) 50vw, 100vw']) ?>
            </div>
<?php endif; ?>
        </div>
    </div>
</section>
<?php endif; ?>
