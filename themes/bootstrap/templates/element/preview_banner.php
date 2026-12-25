<?php
/**
 * @var \App\View\AppView $this
 * @var array<string, mixed> $preview Either id and title (a changeset), or theme (the live site
 *   in another theme); back (admin URL); scheduled (a post's date, UTC, when it is after now).
 */
?>
<div class="preview-banner text-bg-warning py-2" role="status" lang="en">
    <div class="container d-flex flex-wrap gap-2 justify-content-between align-items-center">
<?php if (isset($preview['theme'])) : ?>
        <span><strong>Preview</strong> of the live site in the theme <?= h($preview['theme']) ?>. Visitors still see the current theme.</span>
<?php else : ?>
        <span><strong>Preview</strong> of changeset <?= (int)$preview['id'] ?>: <?= h($preview['title']) ?>. Not live.<?php if (!empty($preview['scheduled'])) : ?>
            This post is scheduled: visitors see it from <?= h($preview['scheduled']) ?> UTC.<?php endif; ?></span>
<?php endif; ?>
<?php if (!empty($preview['back'])) : ?>
        <a class="btn btn-sm btn-dark" href="<?= h($preview['back']) ?>"><?= isset($preview['theme']) ? 'Back to the settings' : 'Back to the changeset' ?></a>
<?php endif; ?>
    </div>
</div>
