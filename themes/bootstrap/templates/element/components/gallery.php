<?php
/**
 * Screenshots or photos in a grid; each opens full size.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $attributes columns
 * @var list<array<string, mixed>> $images
 */
$columns = (int)($attributes['columns'] ?? 3);
?>
<div class="gallery row row-cols-1 row-cols-sm-2 row-cols-lg-<?= $columns ?> g-3 my-4">
<?php foreach ($images as $image) : ?>
    <div class="col">
        <figure class="figure mb-0 w-100">
            <a href="<?= h($image['url']) ?>" class="d-block gallery-link">
                <?= $this->element('image', ['image' => ['inline' => true] + $image, 'class' => 'rounded-2 gallery-image', 'sizes' => '(min-width: 992px) 33vw, (min-width: 576px) 50vw, 100vw']) ?>
            </a>
<?php if (!empty($image['caption'])) : ?>
            <figcaption class="figure-caption mt-1"><?= h($image['caption']) ?></figcaption>
<?php endif; ?>
        </figure>
    </div>
<?php endforeach; ?>
</div>
