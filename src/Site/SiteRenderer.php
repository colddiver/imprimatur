<?php
declare(strict_types=1);

namespace App\Site;

use App\Contact\ContactFormView;
use App\Contact\ContactService;
use App\Markdown\MarkdownRenderer;
use App\Markdown\MediaUrls;
use App\Markdown\RenderContext;
use App\Payment\PaymentButtonView;
use App\Payment\Prices;
use App\Service\SettingsService;
use App\Service\SiteIconService;
use App\Theme\Theme;
use App\Theme\ThemeColors;
use App\Theme\ThemeComponentRenderer;
use App\Theme\ThemeRegistry;
use App\View\AppView;
use Cake\Core\Configure;
use Cake\View\View;
use Cake\View\ViewBuilder;

/**
 * Renders whole pages of the public site with the active theme, from a SiteState. The same
 * code renders the live site, the page cache and previews.
 */
class SiteRenderer
{
    public function __construct(
        private readonly SettingsService $settings = new SettingsService(),
        private readonly MarkdownRenderer $markdown = new MarkdownRenderer(),
        private readonly ?Theme $theme = null,
        private readonly ?Prices $prices = null,
    ) {
    }

    /**
     * A post's date and tags, and the newer and older posts beside it; null for a page.
     *
     * @return array{date: string|null, tags: list<string>, newer: array{title: string, url: string}|null, older: array{title: string, url: string}|null}|null
     */
    public function post(SiteState $state, SiteNode $node, string $linkBase = ''): ?array
    {
        if ($node->type !== 'post') {
            return null;
        }
        $siblings = $state->posts($node->parentId);
        $index = array_search($node->id, array_map(fn(SiteNode $p): int => $p->id, $siblings), true);
        $link = fn(?SiteNode $n): ?array => $n === null ? null : ['title' => $n->title, 'url' => $linkBase . $state->path($n->id)];

        return [
            'date' => $node->postDate,
            'tags' => $node->tags,
            'newer' => $index === false || $index === 0 ? null : $link($siblings[$index - 1]),
            'older' => $index === false ? null : $link($siblings[$index + 1] ?? null),
        ];
    }

    /**
     * The Atom feed of a page with posts, or of a post's page: its address and title; null elsewhere.
     *
     * @return array{url: string, title: string}|null
     */
    public function feed(SiteState $state, SiteNode $node, string $linkBase = ''): ?array
    {
        $page = $node->type === 'post' && $node->parentId !== null ? $state->node($node->parentId) : $node;
        if ($page === null || $state->posts($page->id) === []) {
            return null;
        }

        return [
            'url' => $linkBase . $state->path($page->id) . 'feed.xml',
            'title' => Feed::title($page, (string)$this->settings->site($state->language($page))['site_name']),
        ];
    }

    /**
     * The guide a page belongs to, for a theme's chapter navigation: the highest page above it
     * (or itself) in an unbroken line of pages with its layout, and that page's subpages in
     * reading order (depth first), with the pages before and after this one. Null for a page on
     * its own.
     *
     * @return array{title: string, url: string, pages: list<array{title: string, url: string, depth: int, current: bool}>, previous: array{title: string, url: string}|null, next: array{title: string, url: string}|null}|null
     */
    public function guide(SiteState $state, SiteNode $node, string $linkBase = ''): ?array
    {
        $root = $node;
        foreach (array_reverse($state->ancestors($node->id)) as $ancestor) {
            if ($ancestor->layout !== $node->layout) {
                break;
            }
            $root = $ancestor;
        }
        // Posts aren't chapters.
        $sequence = [$root, ...array_filter($state->visibleNodes($root->id), fn(SiteNode $n): bool => $n->type !== 'post')];
        $sequence = array_values($sequence);
        if (count($sequence) < 2) {
            return null;
        }
        $rootDepth = count($state->ancestors($root->id));
        $link = fn(SiteNode $n): array => ['title' => $n->title, 'url' => $linkBase . $state->path($n->id)];
        $pages = [];
        $index = 0;
        foreach ($sequence as $i => $page) {
            if ($page->id === $node->id) {
                $index = $i;
            }
            $pages[] = $link($page) + [
                'depth' => count($state->ancestors($page->id)) - $rootDepth,
                'current' => $page->id === $node->id,
            ];
        }

        return $link($root) + [
            'pages' => $pages,
            'previous' => $index > 0 ? $link($sequence[$index - 1]) : null,
            'next' => isset($sequence[$index + 1]) ? $link($sequence[$index + 1]) : null,
        ];
    }

    /**
     * @param string $linkBase '' for the live site, '/admin/preview/<id>' for a preview.
     * @param array<string, mixed>|null $preview Banner data in a preview: id, title.
     * @param array<string, mixed>|null $contactForm After a contact form was sent from this page:
     *   status (sent, invalid, limited, forbidden), values, errors, notice (ContactResult::formState()).
     * @param array<string, mixed>|null $paymentButton After a payment button was used: key, status
     *   (thanks, failed), notice.
     */
    public function page(
        SiteState $state,
        SiteNode $node,
        string $linkBase = '',
        ?array $preview = null,
        ?array $contactForm = null,
        ?array $paymentButton = null,
    ): RenderedPage {
        return SiteLocale::in(
            $state->language($node),
            fn(): RenderedPage => $this->renderPage($state, $node, $linkBase, $preview, $contactForm, $paymentButton),
        );
    }

    /**
     * @param array<string, mixed>|null $preview
     * @param array<string, mixed>|null $contactForm
     * @param array<string, mixed>|null $paymentButton
     */
    private function renderPage(
        SiteState $state,
        SiteNode $node,
        string $linkBase,
        ?array $preview,
        ?array $contactForm,
        ?array $paymentButton,
    ): RenderedPage {
        $theme = $this->theme();
        $view = $this->view($theme, $theme->layoutFor($node->layout));

        // Component templates render first, and may use the theme's assets (icons).
        $view->set('themeUrl', $theme->assetUrl());
        $view->set('contactForm', ContactFormView::data(
            $node->id,
            $linkBase !== '' || $preview !== null,
            $contactForm,
            (int)$this->settings->get('contact_retention_days') ?: ContactService::DEFAULT_RETENTION_DAYS,
        ));
        $view->set('paymentForm', PaymentButtonView::data($node->id, $linkBase !== '' || $preview !== null, $paymentButton));
        $components = new ThemeComponentRenderer($view);
        $context = new RenderContext(
            $state,
            $components,
            new MediaUrls(widths: $theme->imageWidths, language: $node->language),
            $linkBase,
            prices: $this->prices,
            nodeId: $node->id,
        );
        $content = $this->markdown->render($node->body, $context);

        $path = (string)$state->path($node->id);
        $language = $state->language($node);
        $menus = new MenuResolver($state, $linkBase, $path, $language);
        $ogImage = null;
        if ($node->ogMediaAssetId !== null) {
            $media = $state->mediaById($node->ogMediaAssetId);
            $ogImage = $media === null ? null : (new MediaUrls())->original($media);
        }

        $view->set($this->commonVars($theme, $state, $menus, $preview, $language) + [
            'page' => $node,
            'translations' => $this->translations($state, $state->translations($node), $language, $linkBase),
            'content' => $content,
            'components' => $components->used(),
            'path' => $path,
            'canonical' => $this->absolute($path),
            'metaDescription' => $node->metaDescription ?? $node->excerpt,
            'ogImage' => $ogImage === null ? null : $this->absolute($ogImage),
            'breadcrumbs' => array_map(
                fn(SiteNode $a): array => ['title' => $a->title, 'url' => $linkBase . $state->path($a->id)],
                $state->ancestors($node->id),
            ),
            'toc' => $context->headings,
            'post' => $this->post($state, $node, $linkBase),
            'feed' => $this->feed($state, $node, $linkBase),
            'guide' => $this->guide($state, $node, $linkBase),
            'subpages' => array_map(
                fn(SiteNode $c): array => [
                    'title' => $c->title,
                    'url' => $linkBase . $state->path($c->id),
                    'excerpt' => $c->excerpt ?? $c->metaDescription,
                ],
                $state->pages($node->id),
            ),
        ]);

        return new RenderedPage($view->render($theme->templateFor($node->layout)), $context->diagnostics);
    }

    /**
     * The theme's "page not found" page.
     *
     * @param array<string, mixed>|null $preview
     * @param string|null $language The language of the address asked for (Languages::ofPath()).
     */
    public function notFound(SiteState $state, string $linkBase = '', ?array $preview = null, ?string $language = null): string
    {
        $theme = $this->theme();
        $view = $this->view($theme, 'default');
        $view->set($this->pagelessVars($theme, $state, $linkBase, $preview, $language));

        return SiteLocale::in($language ?? $state->languages->main(), fn(): string => $view->render('not_found'));
    }

    /**
     * What the theme's error templates (templates/Error/, layout/error.php) need besides CakePHP's
     * own error variables: the site's name, menus, icons and theme assets, and no page. The public
     * door's ErrorController sets these with the theme, so an error looks like the site.
     *
     * @param string|null $language The language of the address asked for (Languages::ofPath()).
     * @return array<string, mixed>
     */
    public function errorVars(SiteState $state, ?string $language = null): array
    {
        return $this->pagelessVars($this->theme(), $state, '', null, $language);
    }

    /**
     * The theme's error500 template as a static page, for the page cache: nginx serves it when PHP
     * itself doesn't answer (502, 503, 504), so even then the visitor sees the site's look.
     */
    public function serverError(SiteState $state): string
    {
        $theme = $this->theme();
        $view = (new ViewBuilder())
            ->setClassName(AppView::class)
            ->setTheme($theme->pluginName())
            ->setTemplatePath('Error')
            ->setLayout('error')
            ->build();
        $view->set($this->errorVars($state) + [
            'code' => 500,
            'message' => 'An Internal Error Has Occurred.',
            'url' => '/',
        ]);

        return SiteLocale::in($state->languages->main(), fn(): string => $view->render('error500'));
    }

    private function theme(): Theme
    {
        return $this->theme !== null ? ThemeRegistry::load($this->theme) : ThemeRegistry::active();
    }

    /**
     * @param array<string, mixed>|null $preview
     * @return array<string, mixed>
     */
    private function pagelessVars(Theme $theme, SiteState $state, string $linkBase, ?array $preview, ?string $language = null): array
    {
        $language ??= $state->languages->main();
        // No page to translate: the other languages' home pages.
        $homes = array_filter(array_combine($state->languages->all(), array_map($state->home(...), $state->languages->all())));

        return $this->commonVars($theme, $state, new MenuResolver($state, $linkBase, '', $language), $preview, $language) + [
            'page' => null,
            'translations' => $this->translations($state, $homes, $language, $linkBase),
            'content' => '',
            'components' => [],
            'path' => '',
            'canonical' => null,
            'metaDescription' => null,
            'ogImage' => null,
            'breadcrumbs' => [],
            'subpages' => [],
        ];
    }

    /**
     * The versions a visitor can switch between, for the language menu and search engines:
     * empty unless there are at least two.
     *
     * @param array<string, \App\Site\SiteNode> $versions By language.
     * @return list<array{language: string, name: string, url: string, absolute: string|null, current: bool, main: bool}>
     */
    private function translations(SiteState $state, array $versions, string $language, string $linkBase): array
    {
        if (count($versions) < 2) {
            return [];
        }
        $out = [];
        foreach ($versions as $code => $version) {
            $path = (string)$state->path($version->id);
            $out[] = [
                'language' => (string)$code,
                'name' => Languages::name((string)$code),
                'url' => $linkBase . $path,
                'absolute' => $this->absolute($path),
                'current' => $code === $language,
                'main' => $code === $state->languages->main(),
            ];
        }

        return $out;
    }

    private function view(Theme $theme, string $layout): View
    {
        return (new ViewBuilder())
            ->setClassName(AppView::class)
            ->setTheme($theme->pluginName())
            ->setTemplatePath('Site')
            ->setLayout($layout)
            ->build();
    }

    /**
     * @param array<string, mixed>|null $preview
     * @return array<string, mixed>
     */
    private function commonVars(Theme $theme, SiteState $state, MenuResolver $menus, ?array $preview, string $language): array
    {
        $resolved = [];
        foreach ($theme->menus as $name) {
            $resolved[$name] = $menus->resolve($name);
        }

        return [
            'site' => $this->settings->site($language),
            'language' => $language,
            'icons' => (new SiteIconService())->links(),
            'menus' => $resolved,
            'homeUrl' => $menus->homeUrl(),
            'themeUrl' => $theme->assetUrl(),
            // Added to the theme's CSS and JS URLs, so a new theme version reaches browsers that
            // cached the old files (theme assets are cached for a day).
            'themeVersion' => $theme->version,
            'preview' => $preview,
            'isPreview' => $state->isPreview(),
            'themeColors' => self::colors($theme, $this->settings)->variables(),
        ];
    }

    /**
     * The colours an Admin chose for this theme (Settings → Colours).
     */
    public static function colors(Theme $theme, SettingsService $settings): ThemeColors
    {
        $all = json_decode((string)$settings->get('theme_colors'), true);
        $chosen = is_array($all) && is_array($all[$theme->folder] ?? null) ? array_map('strval', $all[$theme->folder]) : [];

        return new ThemeColors($theme, $chosen);
    }

    private function absolute(string $path): ?string
    {
        $base = rtrim((string)Configure::read('Imprimatur.siteUrl'), '/');

        return $base === '' ? null : $base . $path;
    }
}
