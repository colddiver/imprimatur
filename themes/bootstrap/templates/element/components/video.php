<?php
/**
 * A self-hosted video from the media library.
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var array<string, mixed> $attributes src (media data), poster (image data)
 */
$src = $attributes['src'] ?? null;
$poster = $attributes['poster'] ?? null;
?>
<?php if ($src) : ?>
<figure class="figure my-4 w-100">
    <video class="w-100 rounded-2" controls preload="metadata"<?= $poster ? ' poster="' . h($poster['url']) . '"' : '' ?>>
        <source src="<?= h($src['url']) ?>" type="<?= h($src['mime']) ?>">
    </video>
<?php if ($label) : ?>
    <figcaption class="figure-caption"><?= h($label) ?></figcaption>
<?php endif; ?>
</figure>
<?php endif; ?>
