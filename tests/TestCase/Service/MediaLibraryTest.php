<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\Author;
use App\Service\ChangesetException;
use App\Service\MediaService;
use App\Service\MediaUsage;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Datasource\FactoryLocator;

/**
 * Media formats (SVG, AVIF), resized variants and the library's usage and clean-up tools.
 */
class MediaLibraryTest extends ContentTestCase
{
    private function svgFile(string $svg): string
    {
        $file = $this->data . '/upload-' . bin2hex(random_bytes(3)) . '.svg';
        file_put_contents($file, $svg);

        return $file;
    }

    public function testSvgIsSanitizedAndSizedFromItsViewBox(): void
    {
        $cs = (int)$this->changesets->create('Logo', null, $this->author)->get('id');
        $file = $this->svgFile(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 120 40" onload="alert(1)">'
            . '<script>alert(2)</script><rect width="120" height="40" fill="#123"/>'
            . '<a href="javascript:alert(3)"><text x="5" y="25">Hi</text></a>'
            . '<image href="https://tracker.example/pixel.png"/></svg>',
        );
        $upload = $this->media->upload($cs, 'logo', $file, 'logo.svg', ['alt' => 'Logo'], $this->author);

        $stored = (string)file_get_contents($this->media->storedPath($upload['sha256'], 'svg'));
        $this->assertStringContainsString('<rect', $stored);
        foreach (['<script', 'onload', 'javascript:', 'tracker.example'] as $bad) {
            $this->assertStringNotContainsString($bad, $stored, $bad);
        }
        $version = FactoryLocator::get('Table')->get('MediaVersions')->get($upload['version_id']);
        $this->assertSame('image/svg+xml', $version->get('mime_type'));
        $this->assertSame([120, 40], [$version->get('width'), $version->get('height')]);
    }

    public function testSvgWithoutXmlDeclarationIsRecognized(): void
    {
        $file = $this->svgFile('<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>');
        $this->assertSame('image/svg+xml', MediaService::detectType($file));
    }

    public function testPublishedSvgHasNoVariants(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Logo', null, $this->author)->get('id');
        $file = $this->svgFile('<svg xmlns="http://www.w3.org/2000/svg" width="800" height="200"><rect width="800" height="200"/></svg>');
        $upload = $this->media->upload($cs, 'wordmark', $file, null, ['alt' => 'Wordmark'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:wordmark)\n"], $this->author);
        $this->publisher->publish($cs, null);

        $public = $this->data . '/media/public/' . $upload['sha256'];
        $this->assertSame(['wordmark.svg'], array_map('basename', glob($public . '/*') ?: []));
        $html = (string)file_get_contents($this->data . '/cache/site/apps/example-app/index.html');
        $this->assertStringContainsString('src="/m/' . $upload['sha256'] . '/wordmark.svg"', $html);
        $this->assertStringNotContainsString('<picture>', $html);
    }

    public function testPublishedImagesGetWebpAndFallbackVariantsInAPicture(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Photo', null, $this->author)->get('id');
        $upload = $this->media->upload($cs, 'shot', $this->pngFile(1200, 800), null, ['alt' => 'A shot'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:shot)\n"], $this->author);
        $this->publisher->publish($cs, null);

        $public = $this->data . '/media/public/' . $upload['sha256'];
        foreach (['shot-480.webp', 'shot-480.png', 'shot-960.webp', 'shot-960.png'] as $variant) {
            $this->assertFileExists($public . '/' . $variant);
        }
        $this->assertSame(480, getimagesize($public . '/shot-480.png')[0] ?? null);

        $html = (string)file_get_contents($this->data . '/cache/site/apps/example-app/index.html');
        $base = '/m/' . $upload['sha256'] . '/shot';
        $this->assertStringContainsString('<picture><source type="image/webp" srcset="' . $base . '-480.webp 480w, ' . $base . '-960.webp 960w"', $html);
        $this->assertStringContainsString('srcset="' . $base . '-480.png 480w, ' . $base . '-960.png 960w, ' . $base . '.png 1200w"', $html);
    }

    public function testJpegFallbackForNonPngImages(): void
    {
        $ids = $this->publishBasicSite();
        $image = imagecreatetruecolor(1000, 600);
        $file = $this->data . '/photo.webp';
        imagewebp($image, $file);
        $cs = (int)$this->changesets->create('WebP', null, $this->author)->get('id');
        $upload = $this->media->upload($cs, 'photo', $file, null, ['alt' => 'Dark'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:photo)\n"], $this->author);
        $this->publisher->publish($cs, null);

        $this->assertFileExists($this->data . '/media/public/' . $upload['sha256'] . '/photo-960.jpg');
    }

    public function testAvifIsAcceptedWhereGdSupportsIt(): void
    {
        if (!MediaService::avifSupported()) {
            $this->markTestSkipped('GD here has no AVIF support (the image has).');
        }
        $image = imagecreatetruecolor(600, 400);
        $file = $this->data . '/photo.avif';
        imageavif($image, $file);
        $cs = (int)$this->changesets->create('AVIF', null, $this->author)->get('id');
        $upload = $this->media->upload($cs, 'avif-photo', $file, null, ['alt' => 'x'], $this->author);
        $this->assertFileExists($this->media->storedPath($upload['sha256'], 'avif'));
    }

    public function testUsageListsLivePagesAndDrafts(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Shot', null, $this->author)->get('id');
        $this->media->upload($cs, 'used', $this->pngFile(), null, ['alt' => 'Used'], $this->author);
        $this->media->upload($cs, 'spare', $this->pngFile(), null, ['alt' => 'Spare'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:used)\n"], $this->author);
        $this->publisher->publish($cs, null);

        $usage = new MediaUsage();
        $this->assertSame([['id' => $ids['app'], 'title' => 'Example App', 'path' => '/apps/example-app/']], $usage->live()['used']);
        $this->assertArrayNotHasKey('spare', $usage->live());

        $draft = (int)$this->changesets->create('Use the spare', null, $this->author)->get('id');
        $this->changesets->savePage($draft, $ids['home'], ['body' => "![](media:spare)\n"], $this->author);
        $this->assertSame([['id' => $draft, 'title' => 'Use the spare']], $usage->inOpenChangesets('spare'));
    }

    public function testOldVersionsFilesCanBeDeleted(): void
    {
        $ids = $this->publishBasicSite();
        $first = (int)$this->changesets->create('v1', null, $this->author)->get('id');
        $v1 = $this->media->upload($first, 'shot', $this->pngFile(1200, 800), null, ['alt' => 'One'], $this->author);
        $this->changesets->savePage($first, $ids['app'], ['body' => "![](media:shot)\n"], $this->author);
        $this->publisher->publish($first, null);

        try {
            $this->media->purgeVersion($v1['version_id'], $this->author);
            $this->fail('the live version was deleted');
        } catch (ChangesetException) {
        }

        $second = (int)$this->changesets->create('v2', null, $this->author)->get('id');
        $v2 = $this->media->upload($second, 'shot', $this->pngFile(900, 600), null, ['alt' => 'Two'], $this->author);
        try {
            $this->media->purgeVersion($v1['version_id'], $this->author);
            $this->fail('a version an open changeset starts from was deleted');
        } catch (ChangesetException) {
        }
        $publishId = $this->publisher->publish($second, null);

        $this->media->purgeVersion($v1['version_id'], Author::system());
        $this->assertFileDoesNotExist($this->media->storedPath($v1['sha256'], 'png'));
        $this->assertNotNull(FactoryLocator::get('Table')->get('MediaVersions')->get($v1['version_id'])->get('purged'));
        $this->assertFileExists($this->media->storedPath($v2['sha256'], 'png'));

        // Reverting to the deleted file is blocked by the checks, not silently broken.
        $revert = $this->publisher->revert($publishId, $this->author);
        $this->expectException(ChangesetException::class);
        $this->publisher->publish($revert, null);
    }

    public function testAFileSharedWithALaterVersionIsKept(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('v1', null, $this->author)->get('id');
        $v1 = $this->media->upload($cs, 'shot', $this->pngFile(), null, ['alt' => 'One'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:shot)\n"], $this->author);
        $this->publisher->publish($cs, null);
        // New alt text: a new version with the same file.
        $alt = (int)$this->changesets->create('alt', null, $this->author)->get('id');
        $this->media->updateMeta($alt, 'shot', ['alt' => 'Better'], $this->author);
        $this->publisher->publish($alt, null);

        $this->media->purgeVersion($v1['version_id'], $this->author);
        $this->assertFileExists($this->media->storedPath($v1['sha256'], 'png'), 'the live version still uses this file');
    }

    /**
     * Publishes "shot" on the app page and "spare" on no page.
     *
     * @return array{shot: array<string, mixed>, spare: array<string, mixed>, ids: array<string, int>}
     */
    private function shotAndSpare(): array
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('media', null, $this->author)->get('id');
        $shot = $this->media->upload($cs, 'shot', $this->pngFile(1200, 800), null, ['alt' => 'Shot'], $this->author);
        $spare = $this->media->upload($cs, 'spare', $this->pngFile(1000, 700), null, ['alt' => 'Spare'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:shot)\n"], $this->author);
        $this->publisher->publish($cs, null);

        return ['shot' => $shot, 'spare' => $spare, 'ids' => $ids];
    }

    public function testUnusedMediaIsDeletedWithItsFiles(): void
    {
        ['spare' => $spare] = $this->shotAndSpare();
        $public = $this->data . '/media/public/' . $spare['sha256'];
        $this->assertFileExists($public . '/spare.png');
        $this->assertFileExists($public . '/spare-480.webp');

        $this->media->deleteAsset('spare');

        $asset = FactoryLocator::get('Table')->get('MediaAssets')->get($spare['asset_id']);
        $this->assertNotNull($asset->get('deleted'));
        $this->assertNotNull(FactoryLocator::get('Table')->get('MediaVersions')->get($spare['version_id'])->get('purged'));
        $this->assertFileDoesNotExist($this->media->storedPath($spare['sha256'], 'png'));
        $this->assertDirectoryDoesNotExist($public);
        $state = (new SiteStateFactory())->published();
        $this->assertNull($state->media('spare'));
        $this->assertNotNull($state->media('shot'));

        // Gone from the library: a second delete finds nothing.
        $this->expectException(ChangesetException::class);
        $this->media->deleteAsset('spare');
    }

    public function testMediaOnALivePageIsKept(): void
    {
        ['shot' => $shot] = $this->shotAndSpare();
        try {
            $this->media->deleteAsset('shot');
            $this->fail('media on a live page was deleted');
        } catch (ChangesetException $e) {
            $this->assertStringContainsString('live page', $e->getMessage());
        }
        $this->assertFileExists($this->media->storedPath($shot['sha256'], 'png'));
    }

    public function testMediaAnOpenChangesetNeedsIsKept(): void
    {
        ['ids' => $ids] = $this->shotAndSpare();
        // A draft page uses "spare"; another changeset uploads "fresh", which isn't live yet.
        $draft = (int)$this->changesets->create('draft', null, $this->author)->get('id');
        $this->changesets->savePage($draft, $ids['home'], ['body' => "![](media:spare)\n"], $this->author);
        $upload = (int)$this->changesets->create('upload', null, $this->author)->get('id');
        $this->media->upload($upload, 'fresh', $this->pngFile(640, 480), null, ['alt' => 'Fresh'], $this->author);

        $this->assertSame(['spare' => [$draft], 'fresh' => [$upload]], (new MediaUsage())->openChangesetNeeds());
        foreach (['spare' => $draft, 'fresh' => $upload] as $name => $changeset) {
            try {
                $this->media->deleteAsset($name);
                $this->fail("$name was deleted while changeset $changeset needs it");
            } catch (ChangesetException $e) {
                $this->assertStringContainsString("changeset $changeset", $e->getMessage());
            }
        }

        // Once those changesets are abandoned, both can go.
        $this->changesets->abandon($draft);
        $this->changesets->abandon($upload);
        $this->media->deleteAsset('spare');
        $this->media->deleteAsset('fresh');
        $this->assertSame([], (new MediaUsage())->openChangesetNeeds());
    }

    public function testTheSameFileUnderAnotherNameKeepsItsFiles(): void
    {
        $ids = $this->publishBasicSite();
        $file = $this->pngFile(1000, 700);
        $cs = (int)$this->changesets->create('twins', null, $this->author)->get('id');
        $one = $this->media->upload($cs, 'twin', $file, null, ['alt' => 'Twin'], $this->author);
        $this->media->upload($cs, 'twin-2', $file, null, ['alt' => 'Twin'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:twin)\n"], $this->author);
        $this->publisher->publish($cs, null);
        $public = $this->data . '/media/public/' . $one['sha256'];
        $this->assertFileExists($public . '/twin-2.png');

        $this->media->deleteAsset('twin-2');

        $this->assertFileExists($this->media->storedPath($one['sha256'], 'png'), '"twin" still uses the stored file');
        $this->assertFileExists($public . '/twin.png');
        $this->assertFileExists($public . '/twin-480.webp');
        $this->assertSame([], glob($public . '/twin-2*') ?: [], 'only the deleted name\'s public files go');
    }

    public function testADeletedNameCanBeUsedAgain(): void
    {
        ['ids' => $ids] = $this->shotAndSpare();
        $this->media->deleteAsset('spare');

        $cs = (int)$this->changesets->create('again', null, $this->author)->get('id');
        $again = $this->media->upload($cs, 'spare', $this->pngFile(800, 600), null, ['alt' => 'Again'], $this->author);
        $this->changesets->savePage($cs, $ids['home'], ['body' => "![](media:spare)\n"], $this->author);
        $this->publisher->publish($cs, null);

        $media = (new SiteStateFactory())->published()->media('spare');
        $this->assertNotNull($media);
        $this->assertSame($again['sha256'], $media->sha256);
        $this->assertSame(800, $media->width);
        $this->assertFileExists($this->data . '/media/public/' . $again['sha256'] . '/spare.png');
    }
}
