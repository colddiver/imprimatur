<?php
/**
 * An image from the media library. Responsive (<picture>: WebP variants, then the same widths
 * in JPEG or PNG), sized to avoid layout shift, lazy-loaded. A block image becomes a
 * <figure>; an image inside text stays inline. A block image with bigger versions than the one
 * shown links to its file, which the lightbox (js/theme.js) opens.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $image url, srcset (WebP), fallbackSrcset, width, height, alt, caption, inline
 * @var string|null $class Extra classes for the <img>.
 * @var string|null $sizes
 * @var bool|null $eager Load immediately (for an image at the top of the page).
 */
// The text column: 1140px from 1200px wide, 960px from 992px (the container).
$sizes ??= $this->Image->sizes($image, ['(min-width: 1200px)' => 1140, '(min-width: 992px)' => 960]);
$img = $this->Image->picture($image, [
    'class' => trim('img-fluid ' . ($class ?? '')),
    'sizes' => $sizes,
    'eager' => !empty($eager),
]);
?>
<?php if (!empty($image['inline'])) : ?>
<?= $img ?>
<?php else : ?>
<figure class="figure content-figure">
<?php if (($image['fallbackSrcset'] ?? '') !== '') : ?>
    <a href="<?= h($image['url']) ?>" class="lightbox-link" data-lightbox><?= $img ?></a>
<?php else : ?>
    <?= $img ?>
<?php endif; ?>
<?php if (!empty($image['caption'])) : ?>
    <figcaption class="figure-caption"><?= h($image['caption']) ?></figcaption>
<?php endif; ?>
</figure>
<?php endif; ?>
