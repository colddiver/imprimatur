<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\SettingsService;
use App\Test\TestCase\AdminSessionTrait;
use App\Test\TestCase\ContentTestCase;
use App\Theme\ThemeRegistry;
use Cake\Core\Configure;
use Cake\TestSuite\IntegrationTestTrait;

/**
 * The public site and the preview over HTTP.
 */
class SiteControllerTest extends ContentTestCase
{
    use AdminSessionTrait;
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
    }

    private function door(string $door): void
    {
        $this->_request = [];
        $this->configRequest(['environment' => [
            'IMPRIMATUR_DOOR' => $door,
            'REMOTE_ADDR' => '192.168.50.20',
            'HTTP_HOST' => $door === 'admin' ? 'admin.example.test' : 'www.example.test',
        ]]);
    }

    public function testPublishedPagesRender(): void
    {
        $this->publishBasicSite();
        $this->door('public');
        $this->get('/apps/example-app/');
        $this->assertResponseOk();
        $this->assertResponseContains('Swim club software.');
        $this->assertResponseContains('<link rel="canonical" href="https://www.example.test/apps/example-app/">');

        $this->door('public');
        $this->get('/');
        $this->assertResponseOk();
        $this->assertResponseContains('Welcome.');
    }

    public function testBootstrapScriptOnlyOnPagesThatNeedIt(): void
    {
        $ids = $this->publishBasicSite();
        $this->door('public');
        $this->get('/apps/');
        $this->assertResponseContains('js/theme.js');
        $version = ThemeRegistry::get('bootstrap')->version;
        $this->assertResponseContains('css/theme.css?v=' . $version, 'a new theme version busts the browser cache');
        $this->assertResponseNotContains('bootstrap.bundle.min.js');
        $this->assertResponseContains('data-nav-toggle="main-menu"');
        $this->assertResponseNotContains('data-bs-toggle');

        $cs = (int)$this->changesets->create('Tabs', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['apps'], [
            'body' => "::::tabs\n:::tab[One]\nFirst.\n:::\n:::tab[Two]\nSecond.\n:::\n::::\n",
        ], $this->author);
        $this->publisher->publish($cs, null);
        $this->door('public');
        $this->get('/apps/');
        $this->assertResponseContains('bootstrap.bundle.min.js');
    }

    public function testThemePreviewOnAdminDoorOnly(): void
    {
        $this->publishBasicSite();
        $this->signIn('editor');
        $this->door('admin');
        $this->get('/admin/theme-preview/bootstrap/apps/example-app/');
        $this->assertResponseOk();
        $this->assertResponseContains('of the live site in the theme Bootstrap');
        $this->assertResponseContains('href="/admin/theme-preview/bootstrap/apps/"');
        $this->assertResponseContains('noindex');

        $this->door('admin');
        $this->get('/admin/theme-preview/nope/');
        $this->assertResponseCode(404);

        $this->door('public');
        $this->get('/admin/theme-preview/bootstrap/');
        $this->assertResponseCode(404);
    }

    public function testAScheduledPostIsNotFoundUntilItsDateButPreviewsShowIt(): void
    {
        $site = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Later', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, [
            'type' => 'post', 'parent_id' => $site['apps'], 'title' => 'Coming soon', 'slug' => 'coming-soon',
            'layout' => 'article', 'body' => 'Soon.', 'post_date' => '2999-06-01 09:00:00',
        ], $this->author);

        $this->signIn('editor');
        $this->door('admin');
        $this->get("/admin/preview/{$cs}/apps/coming-soon/");
        $this->assertResponseOk();
        $this->assertResponseContains('This post is scheduled: visitors see it from 2999-06-01 09:00:00 UTC.');

        $this->publisher->publish($cs, null);
        $this->door('public');
        $this->get('/apps/coming-soon/');
        $this->assertResponseCode(404);
        $this->door('public');
        $this->get('/apps/');
        $this->assertResponseOk();
        $this->assertResponseNotContains('coming-soon');
    }

    public function testUnknownThemeSettingFallsBackToTheDefault(): void
    {
        (new SettingsService())->set('theme', 'removed-theme');
        $this->assertSame('bootstrap', ThemeRegistry::active()->folder);
        (new SettingsService())->set('theme', 'bootstrap');
        $this->assertSame('bootstrap', ThemeRegistry::configured());
    }

    public function testMissingTrailingSlashRedirects(): void
    {
        $this->publishBasicSite();
        $this->door('public');
        $this->get('/apps/example-app');
        $this->assertRedirect('/apps/example-app/');
    }

    public function testUnknownPathIs404WithThemePage(): void
    {
        $this->publishBasicSite();
        $this->door('public');
        $this->get('/nothing-here/');
        $this->assertResponseCode(404);
        $this->assertResponseContains('Page not found');
    }

    public function testAMissingFrenchPageIsNotFoundInFrench(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $cs = (int)$this->changesets->create('FR', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, [
            'title' => 'Accueil', 'body' => 'Bienvenue.', 'translation_of' => $ids['home'], 'language' => 'fr',
        ], $this->author);
        $this->publisher->publish($cs, null);

        $this->door('public');
        $this->get('/fr/');
        $this->assertResponseContains('Bienvenue.');
        $this->door('public');
        $this->get('/fr/rien/');
        $this->assertResponseCode(404);
        $this->assertResponseContains('<html lang="fr">');
        $this->assertResponseContains('href="/" lang="en" hreflang="en">English</a>');
        $this->door('public');
        $this->get('/nothing/');
        $this->assertResponseContains('<html lang="en">');
    }

    public function testOldAddressRedirectsAfterRename(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Rename', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['apps'], ['slug' => 'software'], $this->author);
        $this->publisher->publish($cs, null);

        $this->door('public');
        $this->get('/apps/example-app/');
        $this->assertRedirect('/software/example-app/');
        $this->assertResponseCode(301);
    }

    public function testPreviewShowsUnpublishedChangesOnAdminDoorOnly(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Draft', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['app'], ['body' => 'Draft text.'], $this->author);

        $this->signIn('editor');
        $this->door('admin');
        $this->get("/admin/preview/$cs/apps/example-app/");
        $this->assertResponseOk();
        $this->assertResponseContains('Draft text.');
        $this->assertResponseContains('Preview</strong> of changeset ' . $cs);
        $this->assertResponseContains('href="/admin/preview/' . $cs . '/apps/"', 'links stay in the preview');
        $this->assertResponseContains('noindex');

        $this->door('public');
        $this->get("/admin/preview/$cs/apps/example-app/");
        $this->assertResponseCode(404);

        $this->door('public');
        $this->get('/apps/example-app/');
        $this->assertResponseContains('Swim club software.');
        $this->assertResponseNotContains('Draft text.');
    }

    public function testDraftMediaServedOnlyOnAdminDoor(): void
    {
        $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Image', null, $this->author)->get('id');
        $upload = $this->media->upload($cs, 'draft-image', $this->pngFile(), null, ['alt' => 'x'], $this->author);

        $this->door('public');
        $this->get('/admin/media/' . $upload['version_id']);
        $this->assertResponseCode(404);
    }

    public function testMapImagesAreServedOnBothDoors(): void
    {
        $dir = DATA . 'cache' . DS . 'maps';
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        $file = str_repeat('d', 64) . '.webp';
        file_put_contents($dir . DS . $file, 'RIFF....WEBP');
        try {
            foreach (['public', 'admin'] as $door) {
                $this->door($door);
                $this->get('/_map/' . $file);
                $this->assertResponseOk();
                $this->assertContentType('image/webp');
                $this->assertHeaderContains('Cache-Control', 'immutable');
            }
            $this->door('public');
            $this->get('/_map/' . str_repeat('e', 64) . '.webp');
            $this->assertResponseCode(404);
            $this->get('/_map/..%2Fsecrets.webp');
            $this->assertResponseCode(404);
        } finally {
            unlink($dir . DS . $file);
        }
    }
}
