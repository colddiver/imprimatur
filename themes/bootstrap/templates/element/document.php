<?php
/**
 * The HTML document shared by every layout. Layouts pass the body markup as $body.
 *
 * @var \App\View\AppView $this
 * @var array<string, mixed> $site
 * @var array{url: string, title: string}|null $feed
 * @var list<array{rel: string, href: string, sizes: string|null, type: string|null}> $icons
 * @var array<string, list<array<string, mixed>>> $menus
 * @var string $themeUrl
 * @var string $themeVersion
 * @var string $homeUrl
 * @var string|null $canonical
 * @var string|null $metaDescription
 * @var string|null $ogImage
 * @var \App\Site\SiteNode|null $page
 * @var array<string, mixed>|null $preview
 * @var string $body
 * @var list<string> $components The components this page uses.
 * @var string $bodyClass
 * @var string $language The page's language (BCP 47).
 * @var list<array{language: string, name: string, url: string, absolute: string|null, current: bool, main: bool}> $translations
 */
$title = $page !== null && $page->slug !== 'home' ? $page->title . ' · ' . $site['site_name'] : (string)$site['site_name'];
// Not a page (not found, an error): the view template names it with $this->assign('title', …).
if ($page === null) {
    $title = ($this->fetch('title') ?: __d('bootstrap_theme', 'Page not found')) . ' · ' . $site['site_name'];
}
?>
<!DOCTYPE html>
<html lang="<?= h($language) ?>">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <title><?= h($title) ?></title>
<?php foreach ($icons as $icon) : ?>
    <link rel="<?= h($icon['rel']) ?>" href="<?= h($icon['href']) ?>"<?= $icon['sizes'] ? ' sizes="' . h($icon['sizes']) . '"' : '' ?><?= $icon['type'] ? ' type="' . h($icon['type']) . '"' : '' ?>>
<?php endforeach; ?>
<?php if ($metaDescription) : ?>
    <meta name="description" content="<?= h($metaDescription) ?>">
<?php endif; ?>
<?php if (!empty($feed)) : ?>
    <link rel="alternate" type="application/atom+xml" title="<?= h($feed['title']) ?>" href="<?= h($feed['url']) ?>">
<?php endif; ?>
<?php if ($canonical && empty($preview)) : ?>
    <link rel="canonical" href="<?= h($canonical) ?>">
    <meta property="og:url" content="<?= h($canonical) ?>">
<?php endif; ?>
<?php if ($page !== null && empty($preview)) : ?>
<?php foreach ($translations as $version) : ?>
<?php if ($version['absolute'] !== null) : ?>
    <link rel="alternate" hreflang="<?= h($version['language']) ?>" href="<?= h($version['absolute']) ?>">
<?php if ($version['main']) : ?>
    <link rel="alternate" hreflang="x-default" href="<?= h($version['absolute']) ?>">
<?php endif; ?>
<?php endif; ?>
<?php endforeach; ?>
<?php endif; ?>
<?php if (!empty($preview) || $page === null) : ?>
    <meta name="robots" content="noindex, nofollow">
<?php endif; ?>
    <meta property="og:title" content="<?= h($page->title ?? $site['site_name']) ?>">
    <meta property="og:site_name" content="<?= h($site['site_name']) ?>">
<?php if ($metaDescription) : ?>
    <meta property="og:description" content="<?= h($metaDescription) ?>">
<?php endif; ?>
<?php if ($ogImage) : ?>
    <meta property="og:image" content="<?= h($ogImage) ?>">
<?php endif; ?>
    <script>
        // Follow the system's light or dark mode (Bootstrap color modes).
        document.documentElement.dataset.bsTheme =
            window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light';
    </script>
    <link rel="preload" href="<?= h($themeUrl) ?>fonts/libre-franklin-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin>
<?php
    // Theme assets are served by nginx under /themes/<folder>/ (not CakePHP's plugin asset path),
    // so they are linked by URL; ?v= the theme's version reaches browsers that cached the old files.
    ?>
    <?= $this->Html->css($themeUrl . 'css/bootstrap.min.css') . "\n" ?>
    <?= $this->Html->css($themeUrl . 'css/theme.css?v=' . $themeVersion) . "\n" ?>
    <?= $this->Theme->colorStyle($themeColors ?? null) ?>
    <?= $this->Html->script($themeUrl . 'js/theme.js?v=' . $themeVersion, ['defer' => true, 'data-texts' => (string)json_encode([
        'image' => __d('bootstrap_theme', 'Image'),
        'previous' => __d('bootstrap_theme', 'Previous image'),
        'next' => __d('bootstrap_theme', 'Next image'),
        'close' => __d('bootstrap_theme', 'Close'),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)]) . "\n" ?>
<?php if (array_intersect($components ?? [], ['tabs', 'accordion']) !== []) : ?>
    <?= $this->Html->script($themeUrl . 'js/bootstrap.bundle.min.js', ['defer' => true]) . "\n" ?>
<?php endif; ?>
</head>
<body class="<?= h($bodyClass) ?>">
    <a class="visually-hidden-focusable skip-link" href="#content"><?= h(__d('bootstrap_theme', 'Skip to content')) ?></a>
<?php if (!empty($preview)) : ?>
    <?= $this->element('preview_banner', ['preview' => $preview]) ?>
<?php endif; ?>
    <?= $this->element('header') ?>
    <?= $body ?>
    <?= $this->element('footer') ?>
</body>
</html>
