<?php
/**
 * Screenshots or photos in a grid; each opens full size in the lightbox (js/theme.js), or as the
 * file itself without JavaScript. size=small: thumbnails, square crops around the focal point,
 * six across on wide screens (captions show in the lightbox).
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $attributes columns, size
 * @var list<array<string, mixed>> $images
 */
$thumbnails = ($attributes['size'] ?? 'large') === 'small';
if ($thumbnails) {
    $grid = 'row-cols-3 row-cols-sm-4 row-cols-lg-6 g-2';
    $sizes = '(min-width: 992px) 180px, (min-width: 576px) 25vw, 33vw';
} else {
    $grid = 'row-cols-1 row-cols-sm-2 row-cols-lg-' . (int)($attributes['columns'] ?? 3) . ' g-3';
    $sizes = '(min-width: 992px) 33vw, (min-width: 576px) 50vw, 100vw';
}
?>
<div class="gallery<?= $thumbnails ? ' gallery-thumbnails' : '' ?> row <?= $grid ?> my-4">
<?php foreach ($images as $image) : ?>
    <div class="col">
        <figure class="figure mb-0 w-100">
            <a href="<?= h($image['url']) ?>" class="d-block gallery-link" data-lightbox>
                <?= $this->element('image', ['image' => ['inline' => true] + $image, 'class' => 'rounded-2 gallery-image', 'sizes' => $sizes]) ?>
            </a>
<?php if (!empty($image['caption'])) : ?>
            <figcaption class="figure-caption mt-1<?= $thumbnails ? ' visually-hidden' : '' ?>"><?= h($image['caption']) ?></figcaption>
<?php endif; ?>
        </figure>
    </div>
<?php endforeach; ?>
</div>
