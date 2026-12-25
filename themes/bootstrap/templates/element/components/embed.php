<?php
/**
 * A YouTube or Vimeo video that loads only when the visitor asks for it: until then the page
 * shows the title over the poster (or a plain panel) and a play button, and nothing comes from
 * the video site. js/theme.js swaps in the player on click; without JavaScript the button is a
 * link to the video's page.
 *
 * @var \App\View\AppView $this
 * @var string|null $label The video's title.
 * @var array<string, mixed> $attributes url (VideoUrl::toArray()), poster (image data)
 * @var string $themeUrl
 */
$video = $attributes['url'] ?? null;
if (!$video) {
    return;
}
$poster = $attributes['poster'] ?? null;
$title = trim((string)$label) !== '' ? (string)$label : __d('bootstrap_theme', 'Video');
?>
<figure class="embed my-4">
    <div class="embed-frame ratio ratio-16x9" data-embed="<?= h($video['embedUrl']) ?>" data-embed-title="<?= h($title) ?>">
        <a class="embed-start<?= $poster ? ' embed-has-poster' : '' ?>" href="<?= h($video['watchUrl']) ?>">
<?php if ($poster) : ?>
            <?= $this->element('image', ['image' => ['inline' => true, 'alt' => ''] + $poster, 'class' => 'embed-poster', 'sizes' => $this->Image->sizes($poster, ['(min-width: 1200px)' => 1140, '(min-width: 992px)' => 960])]) ?>
<?php endif; ?>
            <span class="embed-play" aria-hidden="true"><svg width="32" height="32" focusable="false"><use href="<?= h($themeUrl) ?>icons.svg#play-fill"></use></svg></span>
            <span class="embed-text">
                <span class="embed-title"><?= h($title) ?></span>
                <span class="embed-note"><?= h(__d('bootstrap_theme', 'Plays from {0} when you click', $video['name'])) ?></span>
            </span>
        </a>
    </div>
</figure>
