<?php
/**
 * The trail from the top of the site to this page: its ancestors, then the page itself. Built
 * with CakePHP's BreadcrumbsHelper, in Bootstrap's markup (an <ol>, the current page as text).
 *
 * @var \App\View\AppView $this
 * @var list<array{title: string, url: string}> $breadcrumbs
 * @var string $current The page's title.
 * @var string|null $class Extra classes for the <ol>.
 */
$this->Breadcrumbs->setTemplates([
    'wrapper' => '<ol{{attrs}}>{{content}}</ol>',
    'item' => '<li{{attrs}}><a href="{{url}}"{{innerAttrs}}>{{title}}</a></li>',
    'itemWithoutLink' => '<li{{attrs}}>{{title}}</li>',
]);
$this->Breadcrumbs->reset();
foreach ($breadcrumbs as $crumb) {
    // Titles go in as HTML: the helper doesn't escape them.
    $this->Breadcrumbs->add(h($crumb['title']), $crumb['url'], ['class' => 'breadcrumb-item']);
}
$this->Breadcrumbs->add(h($current), null, ['class' => 'breadcrumb-item active', 'aria-current' => 'page']);
?>
    <nav aria-label="<?= h(__d('bootstrap_theme', 'Breadcrumb')) ?>">
        <?= $this->Breadcrumbs->render(['class' => trim('breadcrumb ' . ($class ?? ''))]) . "\n" ?>
    </nav>
