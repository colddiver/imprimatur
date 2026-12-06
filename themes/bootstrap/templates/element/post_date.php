<?php
/**
 * A post's date as a <time>, written out in the site's language ("December 6, 2026").
 *
 * @var \App\View\AppView $this
 * @var string|null $date "Y-m-d H:i:s", UTC.
 * @var string $class
 */
if (empty($date)) {
    return;
}
$time = new \Cake\I18n\DateTime($date, 'UTC');
?>
<time class="<?= h($class ?? 'post-date') ?>" datetime="<?= h($time->format('Y-m-d')) ?>"><?= h($time->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::NONE])) ?></time>
