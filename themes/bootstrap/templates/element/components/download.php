<?php
/**
 * A file to download, as a card: an icon, the title (the label, or the file's name), and its type
 * and size.
 *
 * @var \App\View\AppView $this
 * @var string|null $label
 * @var array<string, mixed> $attributes file (media data: url, name, extension, bytes)
 * @var string $themeUrl
 */
$file = $attributes['file'] ?? null;
if (!$file) {
    return;
}
$title = trim((string)$label) !== '' ? (string)$label : ucfirst(str_replace('-', ' ', (string)$file['name']));
$meta = array_filter([
    strtoupper((string)($file['extension'] ?? '')),
    !empty($file['bytes']) ? $this->Number->toReadableSize((int)$file['bytes']) : null,
]);
?>
<div class="download my-4">
    <a class="download-card" href="<?= h($file['url']) ?>">
        <svg class="download-icon flex-shrink-0" width="28" height="28" aria-hidden="true" focusable="false"><use href="<?= h($themeUrl) ?>icons.svg#file-earmark-arrow-down"></use></svg>
        <span class="download-body">
            <span class="download-title"><?= h($title) ?></span>
<?php if ($meta) : ?>
            <span class="download-meta"><?= h(implode(' · ', $meta)) ?></span>
<?php endif; ?>
        </span>
    </a>
</div>
