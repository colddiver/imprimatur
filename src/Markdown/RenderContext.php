<?php
declare(strict_types=1);

namespace App\Markdown;

use App\Map\StaticMap;
use App\Payment\Prices;
use App\Site\Languages;
use App\Site\SiteNode;
use App\Site\SiteState;
use Cake\Core\Configure;

/**
 * Everything rendering needs besides the Markdown: the site state that links and media resolve
 * against, where links point (live site or a preview), and where problems are collected.
 */
final class RenderContext
{
    /**
     * The page's section headings (## and ###, outside components) in order, each with the id
     * the renderer gave it: a theme's table of contents.
     *
     * @var list<array{level: int, id: string, text: string}>
     */
    public array $headings = [];

    /**
     * @param string $linkBase Prefix for page links: '' on the live site, '/admin/preview/<id>' in a preview.
     */
    public function __construct(
        public readonly SiteState $state,
        public readonly ComponentRendererInterface $components,
        public readonly MediaUrls $mediaUrls = new MediaUrls(),
        public readonly string $linkBase = '',
        public readonly Diagnostics $diagnostics = new Diagnostics(),
        private ?Prices $prices = null,
        private ?StaticMap $maps = null,
        public readonly ?int $nodeId = null,
    ) {
    }

    /**
     * A `page:<id>` reference to a page on the site, as its id; null with an error otherwise.
     */
    public function resolvePage(string $ref): ?int
    {
        if (!preg_match('/^page:(\d+)$/', $ref, $m)) {
            $this->diagnostics->error(sprintf('"%s" isn\'t a page: write page:<id>.', $ref));

            return null;
        }
        if ($this->state->path((int)$m[1]) === null) {
            $this->diagnostics->error(sprintf('Page %d isn\'t on the site (or isn\'t visible).', (int)$m[1]));

            return null;
        }

        return $this->translated((int)$m[1]);
    }

    /**
     * A page reference as a reader of this page gets it: the page's version in this page's
     * language, when there is one. A link from a page to one of its own translations is meant
     * as such, and stays.
     */
    private function translated(int $id): int
    {
        $from = $this->nodeId === null ? null : $this->state->node($this->nodeId);
        $to = $this->state->node($id);
        if ($from === null || $to === null || SiteState::translationGroup($from) === SiteState::translationGroup($to)) {
            return $id;
        }

        return $this->state->inLanguage($id, $this->state->language($from));
    }

    /**
     * The posts a `posts` component lists: under $pageId (by default the page being rendered),
     * newest first, only those tagged $tag when given, at most $limit.
     *
     * @return list<array{title: string, url: string, date: string|null, excerpt: string|null, tags: list<string>, image: array<string, mixed>|null}>
     */
    public function posts(?int $pageId, ?int $limit, ?string $tag): array
    {
        $parent = $pageId ?? $this->nodeId;
        if ($parent === null) {
            return [];
        }
        $posts = $this->state->posts($parent);
        if ($tag !== null && $tag !== '') {
            $wanted = mb_strtolower($tag);
            $posts = array_values(array_filter(
                $posts,
                fn(SiteNode $p): bool => in_array($wanted, array_map('mb_strtolower', $p->tags), true),
            ));
        }
        if ($posts === []) {
            $this->diagnostics->warning('Posts: no posts to list yet; the list stays empty until one is published.');
        }

        return array_map(function (SiteNode $post): array {
            $media = $post->ogMediaAssetId === null ? null : $this->state->mediaById($post->ogMediaAssetId);
            $excerpt = $post->excerpt ?? $post->metaDescription;

            return [
                'title' => $post->title,
                'url' => $this->linkBase . $this->state->path($post->id),
                'date' => $post->postDate,
                // Not when it only repeats the title.
                'excerpt' => $excerpt !== null && mb_strtolower($excerpt) !== mb_strtolower($post->title) ? $excerpt : null,
                'tags' => $post->tags,
                'image' => $media !== null && $media->isImage() ? ['inline' => true, 'alt' => ''] + $this->mediaUrls->data($media) : null,
            ];
        }, array_slice($posts, 0, $limit ?? count($posts)));
    }

    /**
     * What a theme needs to show a map: the still image (made from map tiles on first use), the
     * view (middle and zoom), each pin with its link on OpenStreetMap, and what the live map
     * needs (tile server, credit, script). Without an image (maps off, or the tile server didn't
     * answer, with a warning) the theme shows the links alone.
     *
     * @param non-empty-list<array{lat: float, lon: float, label: string}> $pins
     * @return array<string, mixed>
     */
    public function staticMap(array $pins, ?int $zoom): array
    {
        $this->maps ??= new StaticMap();
        $view = StaticMap::view($pins, $zoom);
        $image = $this->maps->image($pins, $view);
        if ($image === null && $this->maps->enabled()) {
            $this->diagnostics->warning(
                'Map: the map image couldn\'t be made (the tile server didn\'t answer); the page lists links to the places instead.',
            );
        }
        $pinZoom = max($view['zoom'], 15);

        return [
            'image' => $image,
            'width' => StaticMap::WIDTH,
            'height' => StaticMap::HEIGHT,
            'center' => [$view['lat'], $view['lon']],
            'zoom' => $view['zoom'],
            'pins' => array_map(fn(array $pin): array => $pin + ['link' => StaticMap::link($pin['lat'], $pin['lon'], $pinZoom)], $pins),
            'live' => $this->maps->enabled() ? [
                'tiles' => $this->maps->tileUrl(),
                'script' => '/js/site/map.js',
                'style' => '/js/site/map.css',
            ] : null,
            'attribution' => (string)Configure::read('Imprimatur.mapAttribution'),
            'attributionUrl' => (string)Configure::read('Imprimatur.mapAttributionUrl'),
        ];
    }

    /**
     * Resolves a payment button's price key to what the theme shows (amount, currency, how
     * often), or records an error. Prices come from Admin → Payments, loaded on first use.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePrice(string $key): ?array
    {
        $this->prices ??= Prices::current();
        if (!$this->prices->enabled) {
            $this->diagnostics->warning('Payment button: payments are turned off in Settings, so the button isn\'t shown.');

            // The theme shows no button, only a notice when someone just tried to use it.
            return ['key' => $key, 'available' => false];
        }
        $problem = $this->prices->problem($key);
        if ($problem !== null) {
            $this->diagnostics->error(sprintf('Payment button: %s.', $problem));

            return null;
        }

        return $this->prices->byKey[$key]->toArray();
    }

    /**
     * Resolves a `page:<id>[#anchor]` reference or an external URL. Records an error and
     * returns null when it can't be used.
     */
    public function resolveLink(string $href): ?string
    {
        if (preg_match('/^page:(\d+)(#[A-Za-z0-9_-]+)?$/', $href, $m)) {
            $path = $this->state->path($this->translated((int)$m[1]));
            if ($path === null) {
                $this->diagnostics->error(sprintf('Link to page %s, which won\'t exist on the site.', $m[1]));

                return null;
            }

            return $this->linkBase . $path . ($m[2] ?? '');
        }
        if (preg_match('#^(https?://[^\s]+|mailto:[^\s@]+@[^\s]+)$#i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '#')) {
            return $href;
        }
        if (str_starts_with($href, '/')) {
            $this->diagnostics->warning(sprintf('Link "%s" is a path: use page:<id> so it survives moves.', $href));

            return $href;
        }
        $this->diagnostics->error(sprintf('Link "%s" is not a page:<id>, http(s) or mailto link.', $href));

        return null;
    }

    /**
     * Resolves `media:<name>` to image data, or records an error. Alt text written in the
     * Markdown wins over the asset's own; one of them is required for an image.
     *
     * @return array<string, mixed>|null
     */
    public function resolveMedia(string $ref, bool $imageOnly = true, ?string $alt = null): ?array
    {
        if (!preg_match('/^media:([a-z0-9]+(?:-[a-z0-9]+)*)$/', $ref, $m)) {
            $this->diagnostics->error(sprintf('"%s": images must come from the media library (media:<name>).', $ref));

            return null;
        }
        $media = $this->state->media($m[1]);
        if ($media === null) {
            $this->diagnostics->error(sprintf('Media "%s" doesn\'t exist.', $m[1]));

            return null;
        }
        if ($imageOnly && !$media->isImage()) {
            $this->diagnostics->error(sprintf('Media "%s" is not an image.', $m[1]));

            return null;
        }
        $data = $this->mediaUrls->data($media);
        if ($alt !== null && trim($alt) !== '') {
            $data['alt'] = trim($alt);
        }
        $language = $this->mediaUrls->language;
        if ($media->isImage() && trim((string)$data['alt']) === '') {
            $this->diagnostics->error(sprintf('Image "%s" has no alt text.', $m[1]));
        } elseif ($media->isImage() && $language !== null && trim((string)$alt) === '' && !isset($media->translations[$language]['alt'])) {
            $this->diagnostics->warning(sprintf(
                'Image "%s" has no alt text in %s: the main language\'s is used. Add it in Media, or on the page.',
                $m[1],
                Languages::name($language),
            ));
        }

        return $data;
    }
}
