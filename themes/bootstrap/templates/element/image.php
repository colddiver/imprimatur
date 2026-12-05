<?php
/**
 * An image from the media library. Responsive (<picture>: WebP variants, then the same widths
 * in JPEG or PNG), sized to avoid layout shift, lazy-loaded. A block image becomes a
 * <figure>; an image inside text stays inline.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $image url, srcset (WebP), fallbackSrcset, width, height, alt, caption, inline
 * @var string|null $class Extra classes for the <img>.
 * @var string|null $sizes
 * @var bool|null $eager Load immediately (for an image at the top of the page).
 */
$imgClass = trim('img-fluid ' . ($class ?? ''));
$sizes ??= '(min-width: 992px) 960px, 100vw';
$responsive = ($image['fallbackSrcset'] ?? '') !== '';
$attrs = sprintf(
    'src="%s" alt="%s" class="%s" loading="%s" decoding="async"%s%s%s',
    h($image['url']),
    h($image['alt']),
    h($imgClass),
    !empty($eager) ? 'eager' : 'lazy',
    $image['width'] ? ' width="' . (int)$image['width'] . '"' : '',
    $image['height'] ? ' height="' . (int)$image['height'] . '"' : '',
    $responsive ? ' srcset="' . h($image['fallbackSrcset']) . '" sizes="' . h($sizes) . '"' : '',
);
$focal = sprintf('object-position: %d%% %d%%', round($image['focalX'] * 100), round($image['focalY'] * 100));
$attrs .= ' style="' . h($focal) . '"';
$img = $responsive && $image['srcset'] !== ''
    ? '<picture><source type="image/webp" srcset="' . h($image['srcset']) . '" sizes="' . h($sizes) . '"><img ' . $attrs . '></picture>'
    : '<img ' . $attrs . '>';
?>
<?php if (!empty($image['inline'])) : ?>
<?= $img ?>
<?php else : ?>
<figure class="figure content-figure">
    <?= $img ?>
<?php if (!empty($image['caption'])) : ?>
    <figcaption class="figure-caption"><?= h($image['caption']) ?></figcaption>
<?php endif; ?>
</figure>
<?php endif; ?>
