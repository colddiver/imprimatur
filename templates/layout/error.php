<?php
/**
 * Error layout. Placeholder until the theme system (phase 2) replaces it. Kept dependency-free: no
 * external fonts, no framework CSS.
 *
 * @var \App\View\AppView $this
 */
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <?= $this->Html->charset() ?>
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= h($this->fetch('title') ?: 'Imprimatur') ?></title>
    <?= $this->element('icon_links') ?>
    <?= $this->element('placeholder_style') ?>
    <?= $this->fetch('meta') ?>
</head>
<body>
    <main class="placeholder">
        <?= $this->Flash->render() ?>
        <?= $this->fetch('content') ?>
    </main>
</body>
</html>
