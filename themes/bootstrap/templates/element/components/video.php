<?php
/**
 * A self-hosted video from the media library.
 *
 * With a poster nothing of the video loads until it is played (a page may hold many), and the
 * poster's size reserves the player's place, so the page doesn't jump: the library doesn't know a
 * video's own size. Without one, the browser reads the video's first frame and size.
 *
 * @var \App\View\AppView $this
 * @var string|null $label The caption, also the player's accessible name.
 * @var array<string, mixed> $attributes src (media data), poster (image data)
 */
$src = $attributes['src'] ?? null;
if (!$src) {
    return;
}
$poster = $attributes['poster'] ?? null;
$sized = !empty($src['width']) && !empty($src['height']) ? $src : $poster;
$video = ['preload' => $poster ? 'none' : 'metadata'];
if ($poster) {
    $video['poster'] = $poster['url'];
}
if (!empty($sized['width']) && !empty($sized['height'])) {
    $video['width'] = $sized['width'];
    $video['height'] = $sized['height'];
}
$name = trim((string)$label) !== '' ? $label : ($poster['alt'] ?? '');
if ($name !== '') {
    $video['aria-label'] = $name;
}
$html = '';
foreach ($video as $attribute => $value) {
    $html .= sprintf(' %s="%s"', $attribute, h($value));
}
?>
<figure class="video my-4">
    <video class="w-100 h-auto rounded-2" controls<?= $html ?>>
        <source src="<?= h($src['url']) ?>" type="<?= h($src['mime']) ?>">
    </video>
<?php if ($label) : ?>
    <figcaption class="figure-caption"><?= h($label) ?></figcaption>
<?php endif; ?>
</figure>
