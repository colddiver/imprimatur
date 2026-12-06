<?php
/**
 * Text beside an image: the image on the left (default) or the right, half the column each; on
 * phones the image comes first, then the text.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $attributes image (image data), side
 * @var string $html The text.
 */
$image = $attributes['image'] ?? null;
$right = ($attributes['side'] ?? 'left') === 'right';
?>
<section class="split row align-items-center g-4 my-5">
<?php if ($image) : ?>
    <div class="col-md-6<?= $right ? ' order-md-2' : '' ?>">
        <?= $this->element('image', [
            'image' => ['inline' => true] + $image,
            'class' => 'split-image rounded-3 shadow-sm',
            'sizes' => $this->Image->sizes($image, ['(min-width: 1200px)' => 560, '(min-width: 992px)' => 470, '(min-width: 768px)' => 350]),
        ]) ?>
    </div>
<?php endif; ?>
    <?php // More room on the side facing the image; the outer edges stay on the column's. ?>
    <div class="<?= $image ? 'col-md-6 ' . ($right ? 'pe-lg-5' : 'ps-lg-5') : 'col-12' ?> split-text">
        <?= $html ?>
    </div>
</section>
