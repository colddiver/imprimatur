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
        $theme = $this->theme !== null ? ThemeRegistry::load($this->theme) : ThemeRegistry::active();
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
            new MediaUrls(widths: $theme->imageWidths),
            $linkBase,
            prices: $this->prices,
        );
        $content = $this->markdown->render($node->body, $context);

        $path = (string)$state->path($node->id);
        $menus = new MenuResolver($state, $linkBase, $path);
        $ogImage = null;
        if ($node->ogMediaAssetId !== null) {
            $media = $state->mediaById($node->ogMediaAssetId);
            $ogImage = $media === null ? null : (new MediaUrls())->original($media);
        }

        $view->set($this->commonVars($theme, $state, $menus, $preview) + [
            'page' => $node,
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
            'subpages' => array_map(
                fn(SiteNode $c): array => [
                    'title' => $c->title,
                    'url' => $linkBase . $state->path($c->id),
                    'excerpt' => $c->excerpt ?? $c->metaDescription,
                ],
                $state->children($node->id),
            ),
        ]);

        return new RenderedPage($view->render('page'), $context->diagnostics);
    }

    /**
     * The theme's "page not found" page.
     *
     * @param array<string, mixed>|null $preview
     */
    public function notFound(SiteState $state, string $linkBase = '', ?array $preview = null): string
    {
        $theme = $this->theme !== null ? ThemeRegistry::load($this->theme) : ThemeRegistry::active();
        $view = $this->view($theme, 'default');
        $view->set($this->commonVars($theme, $state, new MenuResolver($state, $linkBase, ''), $preview) + [
            'page' => null,
            'components' => [],
            'path' => '',
            'canonical' => null,
            'metaDescription' => null,
            'ogImage' => null,
            'breadcrumbs' => [],
            'subpages' => [],
        ]);

        return $view->render('not_found');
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
    private function commonVars(Theme $theme, SiteState $state, MenuResolver $menus, ?array $preview): array
    {
        $resolved = [];
        foreach ($theme->menus as $name) {
            $resolved[$name] = $menus->resolve($name);
        }

        return [
            'site' => $this->settings->all(),
            'icons' => (new SiteIconService())->links(),
            'menus' => $resolved,
            'homeUrl' => $menus->homeUrl(),
            'themeUrl' => $theme->assetUrl(),
            // Added to the theme's CSS and JS URLs, so a new theme version reaches browsers that
            // cached the old files (theme assets are cached for a day).
            'themeVersion' => $theme->version,
            'preview' => $preview,
            'isPreview' => $state->isPreview(),
        ];
    }

    private function absolute(string $path): ?string
    {
        $base = rtrim((string)Configure::read('Imprimatur.siteUrl'), '/');

        return $base === '' ? null : $base . $path;
    }
}
