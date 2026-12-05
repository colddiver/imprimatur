<?php
/**
 * The site icon links for a <head> (admin, login and error pages).
 *
 * @var \App\View\AppView $this
 */
foreach ((new \App\Service\SiteIconService())->links() as $link) :
    ?>
    <link rel="<?= h($link['rel']) ?>" href="<?= h($link['href']) ?>"<?= $link['sizes'] ? ' sizes="' . h($link['sizes']) . '"' : '' ?><?= $link['type'] ? ' type="' . h($link['type']) . '"' : '' ?>>
<?php endforeach; ?>
