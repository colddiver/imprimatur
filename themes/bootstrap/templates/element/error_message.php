<?php
/**
 * The body of a page that isn't a page: not found, an error. A title, a sentence, and the way
 * back to the home page.
 *
 * @var \App\View\AppView $this
 * @var string $homeUrl
 * @var string $heading
 * @var string $text
 * @var int|null $code The HTTP status, shown small above the title.
 */
?>
<div class="error-page py-5 text-center">
<?php if (!empty($code)) : ?>
    <p class="error-code text-body-secondary mb-2"><?= (int)$code ?></p>
<?php endif; ?>
    <h1 class="page-title"><?= h($heading) ?></h1>
    <p class="lead text-body-secondary mt-3"><?= h($text) ?></p>
    <a class="btn btn-primary" href="<?= h($homeUrl) ?>"><?= h(__d('bootstrap_theme', 'Go to the home page')) ?></a>
</div>
