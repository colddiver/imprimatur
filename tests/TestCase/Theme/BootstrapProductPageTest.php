<?php
declare(strict_types=1);

namespace App\Test\TestCase\Theme;

use App\Map\StaticMap;
use App\Site\SiteMedia;
use App\Site\SiteNode;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Theme\ThemeRegistry;
use Cake\Core\Configure;
use DOMDocument;
use DOMElement;
use DOMXPath;
use PHPUnit\Framework\TestCase;

/**
 * The product page's parts in the Bootstrap theme: the hero's app icon and the disabled
 * ("Coming soon") button, rendered through the real templates.
 */
class BootstrapProductPageTest extends TestCase
{
    private function render(string $body, string $layout = 'landing'): DOMXPath
    {
        $node = fn(int $id, string $slug, string $text): SiteNode => new SiteNode(
            $id,
            'page',
            null,
            $id,
            $id,
            ucfirst($slug),
            $slug,
            $text,
            null,
            null,
            $layout,
            null,
            null,
            [],
            false,
        );
        $state = new SiteState(
            [1 => $node(1, 'bikemeter', $body), 2 => $node(2, 'privacy', 'Privacy.')],
            [
                'icon' => new SiteMedia(1, 'icon', 1, str_repeat('a', 64), 'png', 'image/png', 1024, 1024, 'BikeMeter app icon', null, 0.5, 0.5, false),
                'shot' => new SiteMedia(2, 'shot', 2, str_repeat('b', 64), 'png', 'image/png', 1600, 900, 'Screenshot', null, 0.5, 0.5, false),
                'diagram' => new SiteMedia(3, 'diagram', 3, str_repeat('c', 64), 'png', 'image/png', 1000, 600, 'Diagram', null, 0.5, 0.5, false),
                'badge' => new SiteMedia(5, 'badge', 5, str_repeat('f', 64), 'svg', 'image/svg+xml', 120, 40, 'Store badge', null, 0.5, 0.5, false),
                'manual' => new SiteMedia(4, 'sar-manual', 4, str_repeat('e', 64), 'pdf', 'application/pdf', null, null, null, null, 0.5, 0.5, false, 2400000),
                'film' => new SiteMedia(6, 'film', 6, str_repeat('d', 64), 'mp4', 'video/mp4', null, null, null, null, 0.5, 0.5, false),
            ],
            [],
        );
        $page = (new SiteRenderer(theme: ThemeRegistry::get('bootstrap')))->page($state, $state->node(1));
        $this->assertSame([], $page->diagnostics->all());

        $dom = new DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML($page->html, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new DOMXPath($dom);
    }

    private function one(DOMXPath $xpath, string $query): DOMElement
    {
        $nodes = $xpath->query($query);
        $this->assertNotFalse($nodes);
        $this->assertSame(1, $nodes->length, $query);
        $node = $nodes->item(0);
        $this->assertInstanceOf(DOMElement::class, $node);

        return $node;
    }

    public function testHeroIconSitsInTheHeroTextAboveTheTitle(): void
    {
        foreach (['', ' image="media:shot"', ' image="media:shot" layout=cover', ' variant=dark'] as $more) {
            foreach (['landing', 'default', 'wide'] as $layout) {
                $xpath = $this->render(":::hero{icon=\"media:icon\"$more}\n# BikeMeter\nYour ride, measured.\n:::", $layout);
                $icon = $this->one($xpath, '//section[contains(@class, "hero")]//*[contains(@class, "hero-text")]//img[contains(@class, "hero-icon")]');
                $this->assertSame('BikeMeter app icon', $icon->getAttribute('alt'), $more);
                $this->assertSame('eager', $icon->getAttribute('loading'));
                $this->assertSame('96px', $icon->getAttribute('sizes'));
                // The icon comes first, then the title.
                $text = $this->one($xpath, '//*[contains(@class, "hero-text")]');
                $first = $xpath->query('./*[1]', $text)?->item(0);
                $this->assertInstanceOf(DOMElement::class, $first);
                $this->assertContains($first->nodeName, ['img', 'picture'], $more);
                $this->assertSame(1, $xpath->query('.//h1', $text)?->length);
            }
        }
    }

    public function testHeroesWithoutIconAreUnchanged(): void
    {
        $split = $this->render(":::hero{image=\"media:shot\"}\n# Title\n:::");
        $this->assertSame(0, $split->query('//*[contains(@class, "hero-icon")]')?->length);
        $this->one($split, '//section[@class="hero hero-default"]//div[@class="col-lg-6 hero-text"]');
        $this->one($split, '//img[contains(@class, "hero-image")]');

        $cover = $this->render(":::hero{image=\"media:shot\" layout=cover}\n# Title\n:::");
        $this->one($cover, '//section[@class="hero hero-cover"]//img[contains(@class, "hero-cover-image")]');
        $this->assertSame(0, $cover->query('//*[contains(@class, "hero-icon")]')?->length);

        $plain = $this->render(":::hero{variant=dark}\n# Title\n:::");
        $this->one($plain, '//section[@class="hero hero-dark"]//div[@class="col-lg-8 mx-auto text-center hero-text"]');
    }

    public function testDisabledButtonIsNotALink(): void
    {
        foreach (['{disabled}', '{disabled href="page:2"}', '{disabled=true variant=outline}'] as $attributes) {
            $xpath = $this->render("::button[Download on the App Store]$attributes");
            $button = $this->one($xpath, '//*[contains(@class, "content")]//*[contains(@class, "btn-lg")]');
            $this->assertSame('span', $button->nodeName, $attributes);
            $this->assertSame('true', $button->getAttribute('aria-disabled'));
            $this->assertSame('link', $button->getAttribute('role'));
            $this->assertFalse($button->hasAttribute('href'));
            $this->assertFalse($button->hasAttribute('tabindex'), 'not focusable: nothing to trap or skip');
            $this->assertStringContainsString('btn-unavailable', $button->getAttribute('class'));
            $this->assertSame('Download on the App Store Coming soon', trim(preg_replace('/\s+/', ' ', $button->textContent) ?? ''));
            $this->assertSame(0, $xpath->query('//a[contains(@class, "btn-lg")]')?->length);
        }
    }

    public function testEnabledButtonIsAPlainLink(): void
    {
        foreach (['{href="page:2"}', '{href="page:2" disabled=false}'] as $attributes) {
            $xpath = $this->render("::button[Download on the App Store]$attributes");
            $link = $this->one($xpath, '//a[contains(@class, "btn-lg")]');
            $this->assertSame('/privacy/', $link->getAttribute('href'));
            $this->assertFalse($link->hasAttribute('aria-disabled'));
            $this->assertSame('Download on the App Store', trim($link->textContent));
            $this->assertStringNotContainsString('Coming soon', (string)$link->ownerDocument?->saveHTML());
        }
    }

    /**
     * A button with an image (a store's badge) is that image, linked, the button's text its name.
     */
    public function testButtonWithAnImageShowsTheImageAlone(): void
    {
        $href = 'https://apps.apple.com/app/bikemeter/id123?l=en&mt=8';
        foreach (['badge' => 'svg', 'shot' => 'png'] as $name => $extension) {
            foreach (['', ' variant=outline', ' disabled=false'] as $more) {
                $xpath = $this->render(":::hero{icon=\"media:icon\"}\n# BikeMeter\nTagline.\n\n::button[Get \"BikeMeter\"]{href=\"$href\" image=\"media:$name\"$more}\n:::");
                $link = $this->one($xpath, '//*[contains(@class, "hero-text")]//a[@class="btn-image"]');
                $this->assertSame($href, $link->getAttribute('href'));
                $this->assertSame('', trim($link->textContent), 'the image alone, no text beside it');
                $image = $this->one($xpath, '//a[@class="btn-image"]//img');
                $this->assertSame('Get "BikeMeter"', $image->getAttribute('alt'), 'the text, not the media\'s alt');
                $this->assertStringContainsString("/$name.$extension", $image->getAttribute('src'));
                $this->assertSame(0, $xpath->query('//*[contains(@class, "btn-lg")]')?->length, 'no text button');
            }
        }
    }

    public function testDisabledButtonNeverShowsItsImage(): void
    {
        $xpath = $this->render('::button[Download on the App Store]{disabled href="https://apps.apple.com/app/id123" image="media:badge"}');
        $this->assertSame(0, $xpath->query('//*[@class="btn-image"]')?->length);
        $button = $this->one($xpath, '//span[contains(@class, "btn-unavailable")]');
        $this->assertSame('Download on the App Store Coming soon', trim(preg_replace('/\s+/', ' ', $button->textContent) ?? ''));
    }

    public function testStoreLinkWithoutAnImageIsATextButton(): void
    {
        $xpath = $this->render('::button[Download on the App Store]{href="https://apps.apple.com/app/id123"}');
        $link = $this->one($xpath, '//a[contains(@class, "btn-lg")]');
        $this->assertSame('Download on the App Store', trim($link->textContent));
        $this->assertSame(0, $xpath->query('//*[@class="btn-image"]')?->length);
    }

    /**
     * An image in the text is laid out at the column's width (1140px on wide screens, since the
     * column was widened from 44rem in 0.3.11), but never wider than its file: the browser draws it
     * at the size `sizes` gives, so a bigger slot would stretch it.
     */
    public function testTextImagesFillTheColumnButAreNeverStretched(): void
    {
        foreach (['default', 'landing'] as $layout) {
            $wide = $this->one($this->render("Text.\n\n![Screenshot](media:shot)\n\nMore.", $layout), '//figure//img');
            $this->assertSame('(min-width: 1200px) 1140px, (min-width: 992px) 960px, 100vw', $wide->getAttribute('sizes'), $layout);

            $narrow = $this->one($this->render("Text.\n\n![Diagram](media:diagram)\n\nMore.", $layout), '//figure//img');
            $this->assertSame('(min-width: 1200px) 1000px, (min-width: 992px) 960px, 100vw', $narrow->getAttribute('sizes'), $layout);
        }
    }

    /**
     * @return array{0: DOMXPath, 1: DOMXPath} The parent page, then its child.
     */
    private function renderPair(string $parentLayout, string $childLayout, string $parentTitle = 'Projects'): array
    {
        $node = fn(int $id, ?int $parent, string $title, string $slug, string $layout): SiteNode => new SiteNode(
            $id,
            'page',
            $parent,
            $id,
            $id,
            $title,
            $slug,
            ":::hero{variant=dark}\n# $title\nTagline.\n:::\n\nText.",
            null,
            null,
            $layout,
            null,
            null,
            [],
            false,
        );
        $state = new SiteState([
            1 => $node(1, null, $parentTitle, 'projects', $parentLayout),
            2 => $node(2, 1, 'BikeMeter', 'bikemeter', $childLayout),
        ], [], []);
        $renderer = new SiteRenderer(theme: ThemeRegistry::get('bootstrap'));
        $xpaths = [];
        foreach ([1, 2] as $id) {
            $dom = new DOMDocument();
            $previous = libxml_use_internal_errors(true);
            $dom->loadHTML($renderer->page($state, $state->node($id))->html, LIBXML_NONET);
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
            $xpaths[] = new DOMXPath($dom);
        }

        return [$xpaths[0], $xpaths[1]];
    }

    /**
     * A landing page with a parent (an app under Projects) shows its trail in a bar above the
     * hero, but still no title block: the hero carries the name. It had no breadcrumbs at all.
     */
    public function testLandingChildPageHasBreadcrumbsAboveTheHero(): void
    {
        [$parent, $child] = $this->renderPair('landing', 'landing');
        $bar = $this->one($child, '//main/div[contains(@class, "landing-breadcrumb")]');
        $this->assertStringContainsString('container', $bar->getAttribute('class'));
        $link = $this->one($child, '//div[contains(@class, "landing-breadcrumb")]//li[contains(@class, "breadcrumb-item")]/a');
        $this->assertSame('/projects/', $link->getAttribute('href'));
        $current = $this->one($child, '//div[contains(@class, "landing-breadcrumb")]//li[@aria-current="page"]');
        $this->assertSame('BikeMeter', trim($current->textContent));
        // The bar comes before the content (and its hero), and there is no title block.
        $this->assertSame(1, $child->query('//div[contains(@class, "landing-breadcrumb")]/following-sibling::div[@class="content"]//section[contains(@class, "hero")]')?->length);
        $this->assertSame(0, $child->query('//*[contains(@class, "page-head") or contains(@class, "page-title")]')?->length);

        // A top-level landing page has no trail to show.
        $this->assertSame(0, $parent->query('//*[contains(@class, "breadcrumb")]')?->length);
    }

    public function testDefaultChildPageKeepsItsBreadcrumbsInThePageHead(): void
    {
        [, $child] = $this->renderPair('default', 'default');
        $this->one($child, '//div[@class="page-head"]/nav/ol[@class="breadcrumb mb-2"]/li/a[@href="/projects/"]');
        $this->one($child, '//div[@class="page-head"]/h1[@class="page-title"]');
        $this->assertSame(0, $child->query('//*[contains(@class, "landing-breadcrumb")]')?->length);
    }

    /**
     * The trail is built with CakePHP's BreadcrumbsHelper, which doesn't escape titles itself.
     */
    public function testBreadcrumbTitlesAreEscaped(): void
    {
        foreach (['default', 'landing'] as $layout) {
            [, $child] = $this->renderPair($layout, $layout, 'Tips & <b>tricks</b>');
            $link = $this->one($child, '//li[contains(@class, "breadcrumb-item")]/a');
            $this->assertSame('Tips & <b>tricks</b>', $link->textContent, $layout);
            $this->assertSame(0, $child->query('//li[contains(@class, "breadcrumb-item")]//b')?->length);
        }
    }

    /**
     * Gallery images and big figures link to their file, marked for the lightbox (js/theme.js);
     * without JavaScript the link opens the image.
     */
    public function testImagesOpenInTheLightbox(): void
    {
        $xpath = $this->render(":::gallery\n![Screenshot](media:shot)\n![Diagram](media:diagram)\n:::\n\nText.\n\n![Screenshot](media:shot)", 'default');
        $links = $xpath->query('//div[contains(@class, "gallery")]//a[@data-lightbox]');
        $this->assertSame(2, $links?->length);
        $figure = $this->one($xpath, '//figure[contains(@class, "content-figure")]/a[@data-lightbox]');
        $this->assertStringContainsString('/shot.png', $figure->getAttribute('href'));
        $this->assertSame(1, $figure->getElementsByTagName('img')->length);
    }

    public function testSmallFigureHasNothingToEnlarge(): void
    {
        // The icon is 1024px wide; a 300px image has no bigger version to open.
        $node = fn(int $id, string $body): SiteNode => new SiteNode($id, 'page', null, $id, $id, 'Page', 'page', $body, null, null, 'default', null, null, [], false);
        $state = new SiteState(
            [1 => $node(1, "Text.\n\n![Tiny](media:tiny)")],
            ['tiny' => new SiteMedia(9, 'tiny', 9, str_repeat('d', 64), 'png', 'image/png', 300, 200, 'Tiny', null, 0.5, 0.5, false)],
            [],
        );
        $html = (new SiteRenderer(theme: ThemeRegistry::get('bootstrap')))->page($state, $state->node(1))->html;
        $this->assertStringContainsString('content-figure', $html);
        $this->assertStringNotContainsString('data-lightbox', $html);
    }

    public function testThumbnailGallery(): void
    {
        $xpath = $this->render(":::gallery{size=small}\n![Screenshot](media:shot \"The ride\")\n:::", 'default');
        $grid = $this->one($xpath, '//div[contains(@class, "gallery-thumbnails")]');
        $this->assertStringContainsString('row-cols-lg-6', $grid->getAttribute('class'));
        // The caption stays for the lightbox and screen readers, hidden under the thumbnail.
        $this->one($xpath, '//div[contains(@class, "gallery-thumbnails")]//figcaption[contains(@class, "visually-hidden")]');

        $large = $this->one($this->render(":::gallery{columns=2}\n![Screenshot](media:shot)\n:::", 'default'), '//div[contains(@class, "gallery")]');
        $this->assertStringNotContainsString('gallery-thumbnails', $large->getAttribute('class'));
        $this->assertStringContainsString('row-cols-lg-2', $large->getAttribute('class'));
    }

    public function testSplitPutsTheImageOnEitherSide(): void
    {
        $left = $this->render(":::split{image=\"media:shot\"}\n## Plan\nText.\n:::", 'default');
        $section = $this->one($left, '//section[contains(@class, "split")]');
        $columns = $left->query('./div', $section);
        $this->assertSame(2, $columns?->length);
        $image = $columns->item(0);
        $text = $columns->item(1);
        $this->assertInstanceOf(DOMElement::class, $image);
        $this->assertInstanceOf(DOMElement::class, $text);
        // The image comes first in the page (first on phones), on the left on wider screens.
        $this->assertSame(1, $left->query('.//img[contains(@class, "split-image")]', $image)?->length);
        $this->assertStringNotContainsString('order-md-2', $image->getAttribute('class'));
        $this->assertStringContainsString('split-text', $text->getAttribute('class'));
        $this->assertSame('Plan', trim((string)$left->query('.//h2', $text)?->item(0)?->textContent));
        // Never wider than its half of the column, nor than the file.
        $img = $this->one($left, '//img[contains(@class, "split-image")]');
        $this->assertStringContainsString('(min-width: 1200px) 560px', $img->getAttribute('sizes'));

        $right = $this->render(":::split{image=\"media:shot\" side=right}\nText.\n:::", 'default');
        $first = $this->one($right, '//section[contains(@class, "split")]/div[1]');
        $this->assertStringContainsString('order-md-2', $first->getAttribute('class'));
    }

    public function testDownloadCardShowsTypeAndSize(): void
    {
        $xpath = $this->render('::download[SAR Seamanship Reference Manual]{file="media:manual"}', 'default');
        $link = $this->one($xpath, '//div[contains(@class, "download")]/a[contains(@class, "download-card")]');
        $this->assertStringEndsWith('/sar-manual.pdf', $link->getAttribute('href'));
        $this->assertSame('SAR Seamanship Reference Manual', trim((string)$xpath->query('.//*[@class="download-title"]', $link)?->item(0)?->textContent));
        $this->assertSame('PDF · 2.4 MB', trim((string)$xpath->query('.//*[@class="download-meta"]', $link)?->item(0)?->textContent));

        // Without a label, the file's name.
        $untitled = $this->render('::download{file="media:manual"}', 'default');
        $this->assertSame('Sar manual', trim((string)$untitled->query('//*[@class="download-title"]')?->item(0)?->textContent));
    }

    /**
     * With a poster nothing of the video loads before it is played (a post may hold nine), and the
     * poster's size keeps its place on the page.
     */
    public function testVideoWithAPosterLoadsOnlyWhenPlayed(): void
    {
        $xpath = $this->render('::video[The film, "final" cut]{src="media:film" poster="media:shot"}', 'article');
        $video = $this->one($xpath, '//div[contains(@class, "content")]/figure[contains(@class, "video")]/video');
        $this->assertSame('none', $video->getAttribute('preload'));
        $this->assertSame('/m/' . str_repeat('b', 64) . '/shot.png', $video->getAttribute('poster'));
        $this->assertSame(['1600', '900'], [$video->getAttribute('width'), $video->getAttribute('height')]);
        $this->assertStringContainsString('h-auto', $video->getAttribute('class'), 'the height follows the shown width');
        $this->assertSame('The film, "final" cut', $video->getAttribute('aria-label'));
        $this->assertTrue($video->hasAttribute('controls'));
        $this->assertSame('video/mp4', $this->one($xpath, '//video/source')->getAttribute('type'));
        $this->assertSame('The film, "final" cut', trim((string)$this->one($xpath, '//figure/figcaption')->textContent));
    }

    public function testVideoWithoutAPosterReadsItsFirstFrame(): void
    {
        $xpath = $this->render('::video{src="media:film"}', 'article');
        $video = $this->one($xpath, '//video');
        $this->assertSame('metadata', $video->getAttribute('preload'));
        foreach (['poster', 'width', 'height', 'aria-label'] as $attribute) {
            $this->assertFalse($video->hasAttribute($attribute), $attribute);
        }
        $this->assertSame(0, $xpath->query('//figcaption')?->length);

        // Without a caption, the poster's alt text names the player.
        $named = $this->one($this->render('::video{src="media:film" poster="media:shot"}', 'article'), '//video');
        $this->assertSame('Screenshot', $named->getAttribute('aria-label'));
    }

    public function testEmbedLoadsNothingFromTheVideoSiteUntilClicked(): void
    {
        $xpath = $this->render('::embed[Launch day]{url="https://www.youtube.com/watch?v=dQw4w9WgXcQ" poster="media:shot"}', 'default');
        $this->assertSame(0, $xpath->query('//iframe')?->length);
        $frame = $this->one($xpath, '//figure[contains(@class, "embed")]/div[@data-embed]');
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1', $frame->getAttribute('data-embed'));
        $this->assertSame('Launch day', $frame->getAttribute('data-embed-title'));
        // Without JavaScript, a link to the video's page.
        $start = $this->one($xpath, '//a[contains(@class, "embed-start")]');
        $this->assertSame('https://www.youtube.com/watch?v=dQw4w9WgXcQ', $start->getAttribute('href'));
        $this->assertStringContainsString('embed-has-poster', $start->getAttribute('class'));
        // The poster is a local image, decorative behind the title.
        $poster = $this->one($xpath, '//img[contains(@class, "embed-poster")]');
        $this->assertSame('', $poster->getAttribute('alt'));
        $this->assertStringStartsWith('/m/', $poster->getAttribute('src'));
        $this->assertStringContainsString('Plays from YouTube', (string)$start->textContent);
    }

    public function testMapIsAStillImageThatTurnsLive(): void
    {
        $tiles = 'https://tiles.example.com/{z}/{x}/{y}.png';
        $previous = Configure::read('Imprimatur.mapTileUrl');
        Configure::write('Imprimatur.mapTileUrl', $tiles);
        $pins = [['lat' => 45.5, 'lon' => -73.6], ['lat' => 45.52, 'lon' => -73.55]];
        // An image already made for these pins: rendering finds it and fetches nothing.
        $made = (string)(new StaticMap($tiles, TMP . 'tests-maps-seed', fn(string $url): string => self::tilePng()))
            ->image($pins, StaticMap::view($pins));
        $dir = DATA . 'cache' . DS . 'maps';
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        rename(TMP . 'tests-maps-seed' . DS . basename($made), $dir . DS . basename($made));
        rmdir(TMP . 'tests-maps-seed');
        try {
            $xpath = $this->render(":::map\n::pin[The harbour]{lat=45.5 lon=-73.6}\n::pin[The marina]{lat=45.52 lon=-73.55}\n:::", 'default');
        } finally {
            Configure::write('Imprimatur.mapTileUrl', $previous);
            unlink($dir . DS . basename($made));
        }
        $figure = $this->one($xpath, '//figure[contains(@class, "map")]');
        $image = $this->one($xpath, '//div[@class="map-frame"]/img[contains(@class, "map-image")]');
        $this->assertSame($made, $image->getAttribute('src'));
        $this->assertSame('Map: The harbour, The marina', $image->getAttribute('alt'));
        // What the theme's script needs to put the live map in its place.
        $live = json_decode($figure->getAttribute('data-map'), true);
        $this->assertIsArray($live);
        $this->assertSame($tiles, $live['tiles']);
        $this->assertSame('/js/site/map.js', $live['script']);
        $this->assertSame(['lat' => 45.52, 'lon' => -73.55, 'label' => 'The marina'], $live['pins'][1]);
        $this->assertCount(2, $live['center']);
        // The places, numbered like the pins on the image.
        $places = $xpath->query('//ol[contains(@class, "map-places")]/li');
        $this->assertSame(2, $places?->length);
        $this->assertSame('2', trim((string)$xpath->query('.//*[@class="map-number"]', $places->item(1))?->item(0)?->textContent));
        $link = $xpath->query('.//a', $places->item(0))?->item(0);
        $this->assertInstanceOf(DOMElement::class, $link);
        $this->assertSame('https://www.openstreetmap.org/?mlat=45.50000&mlon=-73.60000#map=15/45.50000/-73.60000', $link->getAttribute('href'));
        $this->assertStringContainsString('© OpenStreetMap contributors', (string)$this->one($xpath, '//*[@class="map-credit"]')->textContent);
    }

    public function testMapWithMapsOffListsLinksToThePlaces(): void
    {
        $xpath = $this->render(":::map\n::pin[The harbour]{lat=45.5 lon=-73.6}\n:::", 'default');
        $this->assertSame(0, $xpath->query('//img[contains(@class, "map-image")]')?->length);
        $this->assertSame(0, $xpath->query('//*[@data-map]')?->length);
        $link = $this->one($xpath, '//ol[contains(@class, "map-places")]/li/a');
        $this->assertStringContainsString('#map=15/45.50000/-73.60000', $link->getAttribute('href'));
        $this->assertSame('The harbour', trim((string)$link->textContent));
    }

    private static function tilePng(): string
    {
        $image = imagecreatetruecolor(256, 256);
        ob_start();
        imagepng($image);

        return (string)ob_get_clean();
    }
}
