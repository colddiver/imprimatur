<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\Author;
use App\Service\PeopleService;
use App\Service\SettingsService;
use App\Service\SetupService;
use App\Service\SiteIconService;
use App\Site\SiteStateFactory;
use App\Test\TestCase\AdminSessionTrait;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Http\TestSuite\HttpClientTrait;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Laminas\Diactoros\UploadedFile;
use Psr\Http\Message\RequestInterface;

/**
 * The admin over HTTP: sign-in required, roles, editing into a changeset, publishing.
 */
class AdminTest extends ContentTestCase
{
    use AdminSessionTrait;
    use EmailTrait;
    use HttpClientTrait;
    use IntegrationTestTrait;

    protected function setUp(): void
    {
        parent::setUp();
        FactoryLocator::get('Table')->get('CakeDC/Users.Users')->deleteAll([]);
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    private function admin(): void
    {
        $this->_request = [];
        $this->configRequest(['environment' => [
            'IMPRIMATUR_DOOR' => 'admin',
            'REMOTE_ADDR' => '192.168.50.20',
            'HTTP_HOST' => 'admin.example.test',
        ]]);
    }

    private function publicDoor(): void
    {
        $this->_request = [];
        $this->configRequest(['environment' => [
            'IMPRIMATUR_DOOR' => 'public',
            'REMOTE_ADDR' => '203.0.113.5',
            'HTTP_HOST' => 'www.example.test',
        ]]);
    }

    public function testSignInRequired(): void
    {
        $this->admin();
        $this->get('/admin');
        $this->assertRedirectContains('/admin/login');
    }

    public function testLoginPageExistsOnlyOnAdminDoor(): void
    {
        $this->admin();
        $this->get('/admin/login');
        $this->assertResponseOk();
        $this->assertResponseContains('Sign in');

        $this->_request = [];
        $this->configRequest(['environment' => ['IMPRIMATUR_DOOR' => 'public', 'REMOTE_ADDR' => '192.168.50.20', 'HTTP_HOST' => 'www.example.test']]);
        $this->get('/admin/login');
        $this->assertResponseCode(404);
    }

    public function testPublicDoorSetsNoCookies(): void
    {
        $this->publishBasicSite();
        $this->configRequest(['environment' => ['IMPRIMATUR_DOOR' => 'public', 'REMOTE_ADDR' => '203.0.113.5', 'HTTP_HOST' => 'www.example.test']]);
        $this->get('/apps/');
        $this->assertResponseOk();
        $this->assertCookieNotSet('PHPSESSID');
        $this->assertCookieNotSet('CAKEPHP');
    }

    public function testEditorEditsAPageIntoAChangeset(): void
    {
        $ids = $this->publishBasicSite();
        $this->signIn('editor');
        $this->admin();
        $this->post('/admin/pages/' . $ids['app'], ['title' => 'Example App', 'slug' => 'example-app', 'body' => 'Edited in the admin.', 'layout' => 'default']);
        $this->assertRedirect('/admin/pages/' . $ids['app']);

        $changeset = FactoryLocator::get('Table')->get('Changesets')->find()->where(['state' => 'open'])->first();
        $this->assertNotNull($changeset, 'a changeset was started');
        $this->assertSame('Swim club software.', (new SiteStateFactory())->published()->node($ids['app'])?->body, 'nothing live yet');
        $this->assertSame('Edited in the admin.', (new SiteStateFactory())->forChangeset((int)$changeset->get('id'))->node($ids['app'])?->body);
    }

    public function testNewPageStartsFromAPattern(): void
    {
        $this->publishBasicSite();
        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages/add');
        $this->assertResponseOk();
        $this->assertResponseContains('href="/admin/pages/add?pattern=product"');

        $this->get('/admin/pages/add?pattern=product&parent=3');
        $this->assertResponseOk();
        $this->assertResponseContains('## Features');
        $this->assertResponseContains(':::hero{icon=&quot;media:APP-icon&quot;}');
        $this->assertMatchesRegularExpression('#<option selected[^>]*>landing</option>#', (string)$this->_response?->getBody());
        $this->assertResponseContains('Replace the placeholders');

        // An unknown pattern is a blank page.
        $this->get('/admin/pages/add?pattern=nope');
        $this->assertResponseOk();
        $this->assertResponseNotContains('## Features');
    }

    public function testEditorWritesAPost(): void
    {
        $ids = $this->publishBasicSite();
        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages');
        $this->assertResponseContains('href="/admin/pages/add?type=post&amp;parent=' . $ids['apps'] . '"');
        $this->get('/admin/pages/add?type=post&parent=' . $ids['apps']);
        $this->assertResponseContains('<h1 class="h3 mb-0">New post</h1>');
        $this->assertResponseContains('name="post_date" value="' . gmdate('Y-m-d\T'));
        $this->assertMatchesRegularExpression('#<option selected[^>]*>article</option>#', (string)$this->_response?->getBody());

        $post = ['type' => 'post', 'parent_id' => (string)$ids['apps'], 'title' => 'Version 2', 'slug' => 'version-2',
            'body' => 'Out now.', 'layout' => 'article', 'tags' => 'release, iOS , ', 'post_date' => 'soon'];
        $this->post('/admin/pages/add', $post);
        $this->assertResponseContains('The post date &quot;soon&quot; isn&#039;t a date and time');
        $this->assertResponseContains('value="release, iOS , "', 'the form keeps what was typed');

        $this->admin();
        $this->post('/admin/pages/add', ['post_date' => '2026-11-02T09:30'] + $post);
        $cs = (int)$this->fetchTable('Changesets')->find()->orderBy(['id' => 'DESC'])->firstOrFail()->get('id');
        $this->publisher->publish($cs, null);
        $node = (new SiteStateFactory())->published()->posts($ids['apps'])[0] ?? null;
        $this->assertNotNull($node);
        $this->assertSame(['post', '2026-11-02 09:30:00', ['release', 'iOS']], [$node->type, $node->postDate, $node->tags]);

        // The page list marks it, and editing keeps it a post.
        $this->admin();
        $this->get('/admin/pages');
        $this->assertResponseContains('<span class="badge text-bg-info">post · 2026-11-02</span>');
        $this->get('/admin/pages/' . $node->id);
        $this->assertResponseContains('value="2026-11-02T09:30"');
        $this->assertResponseContains('value="release, iOS"');
    }

    public function testEditorCannotPublish(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['app'], ['body' => 'New'], $this->author);

        $this->signIn('editor');
        $this->admin();
        $this->post("/admin/changesets/$cs/publish");
        $this->assertResponseCode(302);
        $this->assertSame('open', FactoryLocator::get('Table')->get('Changesets')->get($cs)->get('state'));
    }

    public function testPublisherPublishes(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['app'], ['body' => 'Published by a person.'], $this->author);

        $user = $this->signIn('publisher');
        $this->admin();
        $this->post("/admin/changesets/$cs/publish");
        $this->assertRedirect("/admin/changesets/$cs");
        $changeset = FactoryLocator::get('Table')->get('Changesets')->get($cs);
        $this->assertSame('published', $changeset->get('state'));
        $this->assertSame((string)$user->get('id'), $changeset->get('published_by'));
    }

    public function testEditorCannotManagePeopleOrSettings(): void
    {
        $this->signIn('editor');
        foreach (['/admin/people', '/admin/settings', '/admin/system'] as $url) {
            $this->admin();
            $this->get($url);
            $this->assertResponseCode(302, $url);
        }
    }

    public function testAdminSeesSystemInformation(): void
    {
        $this->signIn('admin');
        $this->admin();
        $this->get('/admin/system');
        $this->assertResponseOk();
        $this->assertResponseContains('CakePHP');
        $this->assertResponseContains(Configure::version());
        $this->assertResponseContains(PHP_VERSION);
        $this->assertResponseContains('<code>cakephp/cakephp</code>');
        $this->assertResponseContains('Migrations');
        $this->assertResponseNotContains('DATABASE_URL');

        $this->admin();
        $this->get('/admin/settings');
        $this->assertResponseContains('href="/admin/system"');
    }

    public function testAdminSetsTheSiteIcon(): void
    {
        $this->publishBasicSite();
        $icons = new SiteIconService();
        try {
            $this->signIn('admin');
            $this->admin();
            $file = $this->pngFile(600, 600);
            $this->post('/admin/settings', [
                'site_name' => 'Example',
                'site_tagline' => '',
                'footer_text' => '',
                'site_icon' => new UploadedFile($file, (int)filesize($file), UPLOAD_ERR_OK, 'logo.png', 'image/png'),
            ]);
            $this->assertRedirect('/admin/settings');
            $this->assertTrue($icons->isCustom());

            // Served on the public door, linked from the site's pages with the new version.
            $this->_request = [];
            $this->configRequest(['environment' => ['IMPRIMATUR_DOOR' => 'public', 'REMOTE_ADDR' => '203.0.113.5', 'HTTP_HOST' => 'www.example.test']]);
            $this->get('/favicon.ico');
            $this->assertResponseOk();
            $this->assertContentType('image/x-icon');
            $this->assertSame((string)file_get_contents((string)$icons->path('favicon.ico')), (string)$this->_response->getBody());

            $this->_request = [];
            $this->configRequest(['environment' => ['IMPRIMATUR_DOOR' => 'public', 'REMOTE_ADDR' => '203.0.113.5', 'HTTP_HOST' => 'www.example.test']]);
            $this->get('/apps/');
            $this->assertResponseContains('href="/favicon.ico?v=' . $icons->version() . '"');

            $this->admin();
            $this->post('/admin/settings', ['site_name' => 'Example', 'site_tagline' => '', 'footer_text' => '', 'site_icon_reset' => '1']);
            $this->assertFalse($icons->isCustom());
        } finally {
            $icons->reset();
        }
    }

    public function testAdminSetsThemeAndPublishRule(): void
    {
        $this->signIn('admin');
        $this->admin();
        $this->get('/admin/settings');
        $this->assertResponseContains('href="/admin/theme-preview/bootstrap/"');

        $this->admin();
        $this->post('/admin/settings', [
            'site_name' => 'Example', 'site_tagline' => '', 'footer_text' => '',
            'theme' => '../../etc', 'publish_by_other' => '1',
        ]);
        $settings = new SettingsService();
        $this->assertSame('1', $settings->get('publish_by_other'));
        $this->assertSame('', $settings->get('theme'), 'an unknown theme is ignored');

        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Example', 'site_tagline' => '', 'footer_text' => '', 'theme' => 'bootstrap']);
        $this->assertSame('bootstrap', (new SettingsService())->get('theme'));
        $this->assertSame('', (new SettingsService())->get('publish_by_other'));
    }

    public function testAdminAddsALanguageAndAnEditorTranslatesAPage(): void
    {
        $ids = $this->publishBasicSite();
        $this->signIn('admin');
        $this->admin();
        $this->get('/admin/pages/' . $ids['apps']);
        $this->assertResponseNotContains('id="translations"');

        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Example', 'languages' => 'en, klingon']);
        $this->assertSame('en', (string)(new SettingsService())->languages());
        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Example', 'languages' => 'en, FR']);
        $this->assertSame('en, fr', (string)(new SettingsService())->languages());
        $this->admin();
        $this->get('/admin/settings');
        $this->assertResponseContains('name="site_texts[fr][site_name]"');
        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Example', 'site_texts' => ['fr' => ['site_name' => 'Exemple', 'site_tagline' => ''], 'xx' => ['site_name' => 'No']]]);
        $this->assertSame(['fr' => ['site_name' => 'Exemple']], (new SettingsService())->texts());
        $this->assertSame('en, fr', (string)(new SettingsService())->languages(), 'a form without the field keeps it');

        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages/' . $ids['apps']);
        $this->assertResponseContains('/admin/pages/add?translation_of=' . $ids['apps'] . '&amp;language=fr');
        $this->admin();
        $this->get('/admin/pages/add?translation_of=' . $ids['apps'] . '&language=fr');
        $this->assertResponseContains('name="translation_of" value="' . $ids['apps'] . '"');
        $this->assertResponseContains('Our apps.');
        $this->assertResponseNotContains('id="parent_id"');
        $this->admin();
        $this->post('/admin/pages/add', [
            'title' => 'Applications', 'slug' => 'applications', 'body' => 'Nos applications.', 'layout' => 'default',
            'type' => 'page', 'translation_of' => (string)$ids['apps'], 'language' => 'fr',
        ]);
        $node = FactoryLocator::get('Table')->get('Nodes')->find()->orderByDesc('id')->firstOrFail();
        $this->assertSame(['fr', $ids['apps']], [$node->get('language'), $node->get('translation_of')]);
        $this->assertRedirect('/admin/pages/' . $node->get('id'));
        $this->admin();
        $this->get('/admin/menus/main-fr');
        $this->assertResponseContains('main (Français)');
        $this->admin();
        $this->get('/admin/menus/main-de');
        $this->assertResponseCode(404);
        $changeset = FactoryLocator::get('Table')->get('Changesets')->find()->orderByDesc('id')->firstOrFail();
        $this->publisher->publish((int)$changeset->get('id'), null);
        $this->admin();
        $this->get('/admin/pages');
        $this->assertResponseContains('title="Français">fr</span>');
        $this->admin();
        $this->get('/admin/pages/' . $ids['apps']);
        $this->assertResponseContains('<a href="/admin/pages/' . $node->get('id') . '">edit</a>');
    }

    public function testAnEditorSeesWhatChangedInTheOriginalAndTranslatesAnImagesTexts(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $cs = (int)$this->changesets->create('FR', null, $this->author)->get('id');
        $french = $this->changesets->savePage($cs, null, [
            'title' => 'Applications', 'slug' => 'applications', 'translation_of' => $ids['apps'], 'language' => 'fr',
        ], $this->author)['node_id'];
        $this->media->upload($cs, 'boat', $this->pngFile(20, 20), 'boat.png', ['alt' => 'A boat'], $this->author);
        $this->publisher->publish($cs, null);
        $cs = (int)$this->changesets->create('EN', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['apps'], ['body' => 'Our three apps.'], $this->author);
        $this->publisher->publish($cs, null);

        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages');
        $this->assertResponseContains('>original changed</span>');
        $this->admin();
        $this->get('/admin/pages/' . $ids['apps']);
        $this->assertResponseContains('>original changed</span>', 'beside its French version');
        $this->assertResponseNotContains('id="original-changes"');
        $this->admin();
        $this->get('/admin/pages/' . $french);
        $this->assertResponseContains('<span class="add">+ Our three apps.</span>');
        $this->assertResponseContains('<a href="/admin/pages/' . $ids['apps'] . '">Apps</a>');
        $page = ['title' => 'Applications', 'slug' => 'applications', 'body' => 'Nos trois applications.', 'layout' => 'default'];
        $cs = (int)$this->changesets->create('Catch up', null, $this->author)->get('id');
        $this->session(['Imprimatur' => ['changeset' => $cs]]);
        $this->admin();
        $this->post('/admin/pages/' . $french, $page);
        $this->admin();
        $this->get('/admin/pages/' . $french);
        $this->assertResponseContains('id="original-changes"', 'editing alone doesn\'t clear it');
        $this->admin();
        $this->post('/admin/pages/' . $french, $page + ['matches_original' => '1']);
        $this->admin();
        $this->get('/admin/pages/' . $french);
        $this->assertResponseNotContains('id="original-changes"');

        $this->admin();
        $this->post('/admin/library/boat', [
            'alt' => 'A boat', 'caption' => '', 'translations' => ['fr' => ['alt' => 'Un bateau', 'caption' => '']],
        ]);
        $this->admin();
        $this->get('/admin/library/boat');
        $this->assertResponseContains('name="translations[fr][alt]" lang="fr" value="Un bateau"');
    }

    public function testAdminChoosesTheThemesColours(): void
    {
        $this->publishBasicSite();
        $this->signIn('admin');
        $this->admin();
        $this->get('/admin/settings');
        $this->assertResponseContains('id="color_accent" name="color_accent" value="#0f64a9"');
        $base = ['site_name' => 'Example', 'site_tagline' => '', 'footer_text' => '', 'theme' => 'bootstrap'];

        // Too pale to read: refused, nothing saved.
        $this->admin();
        $this->post('/admin/settings', $base + ['color_accent' => '#ffcc00', 'site_tagline' => 'Not saved']);
        $this->assertRedirect('/admin/settings#colors');
        $this->assertFlashMessageAt(0, 'Accent: #ffcc00 against #ffffff reads at only 1.5:1; it needs at least 4.5:1 to stay readable. Choose a darker or stronger colour. Nothing was saved.');
        $this->assertSame('', (new SettingsService())->get('tagline') ?? '');
        $this->assertSame('', (new SettingsService())->get('theme_colors'));

        $this->admin();
        $this->post('/admin/settings', $base + ['color_accent' => '#B3261E', 'color_brand' => '#02182f', 'color_ink' => '']);
        $this->assertSame('{"bootstrap":{"accent":"#b3261e"}}', (new SettingsService())->get('theme_colors'), 'only what differs from the theme');
        // The site's pages carry them.
        $this->publicDoor();
        $this->get('/');
        $this->assertResponseContains('--imp-accent: #b3261e;');

        // Back to the theme's: no colours left in the page.
        $this->admin();
        $this->post('/admin/settings', $base + ['color_accent' => '#b3261e', 'color_accent_reset' => '1']);
        $this->assertSame('', (new SettingsService())->get('theme_colors'));
        $this->publicDoor();
        $this->get('/');
        $this->assertResponseNotContains('--imp-accent: #');
    }

    public function testOwnChangesetPublishButtonExplainsTheRule(): void
    {
        (new SettingsService())->set('publish_by_other', '1');
        $me = $this->signIn('publisher');
        $cs = (int)$this->changesets->create('Mine', null, Author::user((string)$me->get('id')))->get('id');
        $this->admin();
        $this->get('/admin/changesets/' . $cs);
        $this->assertResponseContains('someone else has to publish it');

        $this->admin();
        $this->post('/admin/changesets/' . $cs . '/publish');
        $this->assertSame('open', $this->changesets->get($cs)->get('state'));
    }

    public function testEditorCannotSetTheSiteIcon(): void
    {
        $this->signIn('editor');
        $this->admin();
        $this->post('/admin/settings', ['site_name' => 'Hacked', 'site_icon_reset' => '1']);
        $this->assertResponseCode(302);
        $this->assertNotSame('Hacked', (new SettingsService())->get('site_name'));
    }

    public function testRepeatedWrongPasswordsLockTheAccount(): void
    {
        $user = $this->createAccount('editor');
        for ($i = 0; $i < 6; $i++) {
            $this->admin();
            $this->post('/admin/login', ['username' => $user->get('username'), 'password' => 'wrong password ' . $i]);
            $this->assertNoRedirect('a wrong password never gets past the login form');
        }

        // The right password no longer gets through while the account is locked.
        $this->admin();
        $this->post('/admin/login', ['username' => $user->get('username'), 'password' => 'correct horse battery staple']);
        $this->assertNoRedirect();
        $users = FactoryLocator::get('Table')->get('CakeDC/Users.Users');
        $this->assertTrue(PeopleService::isLocked($users->get($user->get('id'))));

        // An Admin unlocks it.
        $this->signIn('admin');
        $this->admin();
        $this->post('/admin/people/' . $user->get('id') . '/update', ['do' => 'unlock']);
        $this->assertFalse(PeopleService::isLocked($users->get($user->get('id'))));

        $this->_session = [];
        $this->admin();
        $this->post('/admin/login', ['username' => $user->get('username'), 'password' => 'correct horse battery staple']);
        $this->assertRedirectContains('/admin/verify', 'on to the authenticator code');
    }

    public function testPasswordResetByEmail(): void
    {
        Configure::write('Imprimatur.mail.enabled', true);
        $user = $this->createAccount('editor');

        $this->admin();
        $this->get('/admin/login');
        $this->assertResponseContains('href="/admin/password/forgot"');

        $this->admin();
        $this->post('/admin/password/forgot', ['reference' => $user->get('email')]);
        $this->assertMailSentTo((string)$user->get('email'));
        $token = (string)FactoryLocator::get('Table')->get('CakeDC/Users.Users')->get($user->get('id'))->get('token');
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $token);
        $this->assertMailContainsText('https://admin.example.test/admin/password/reset/' . $token);

        $this->admin();
        $this->get('/admin/password/reset/' . $token);
        $this->assertRedirectContains('/admin/password');
        // The validated link leaves the account in the session; test requests don't carry
        // session writes over, so the next request gets it explicitly.
        $this->session(['Users' => ['resetPasswordUserId' => $user->get('id')]]);

        $this->admin();
        $this->post('/admin/password', ['password' => 'a brand new long passphrase', 'password_confirm' => 'a brand new long passphrase']);
        $this->assertRedirectContains('/admin/login');

        // The link works once.
        $this->assertNull(FactoryLocator::get('Table')->get('CakeDC/Users.Users')->get($user->get('id'))->get('token'));
        $this->_session = [];
        $this->admin();
        $this->get('/admin/password/reset/' . $token);
        $this->assertHeaderNotContains('Location', '/admin/password');

        // The new password works, and the authenticator code is still asked for.
        $this->_session = [];
        $this->admin();
        $this->post('/admin/login', ['username' => $user->get('username'), 'password' => 'a brand new long passphrase']);
        $this->assertRedirectContains('/admin/verify');
    }

    public function testNoEmailResetWithoutMail(): void
    {
        Configure::write('Imprimatur.mail.enabled', false);
        $this->admin();
        $this->get('/admin/login');
        $this->assertResponseNotContains('/admin/password/forgot');
        $this->admin();
        $this->get('/admin/password/forgot');
        $this->assertResponseCode(404);
    }

    public function testSignedOutChangePasswordChangesNothing(): void
    {
        $user = $this->createAccount('editor');
        $this->admin();
        $this->post('/admin/password', ['password' => 'a brand new long passphrase', 'password_confirm' => 'a brand new long passphrase']);
        $this->assertRedirectContains('/admin/login');
        $this->_session = [];
        $this->admin();
        $this->post('/admin/login', ['username' => $user->get('username'), 'password' => 'correct horse battery staple']);
        $this->assertRedirectContains('/admin/verify', 'the old password still works');
    }

    public function testSubmittingNotifiesTelegram(): void
    {
        Configure::write('Imprimatur.telegram', ['token' => '123:secret', 'chatId' => '42']);
        $sent = [];
        $this->mockClientPost(
            'https://api.telegram.org/bot123:secret/sendMessage',
            $this->newClientResponse(200, ['Content-Type: application/json'], '{"ok":true}'),
            ['match' => function (RequestInterface $request) use (&$sent): bool {
                $sent[] = (array)json_decode((string)$request->getBody(), true);

                return true;
            }],
        );
        $cs = (int)$this->changesets->create('Spring update', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, ['title' => 'News', 'slug' => 'news', 'body' => 'Hello.'], $this->author);

        $this->signIn('editor');
        $this->admin();
        $this->post('/admin/changesets/' . $cs . '/submit');
        $this->assertRedirect('/admin/changesets/' . $cs);
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('Ready for review: "Spring update"', (string)$sent[0]['text']);
    }

    public function testLibraryShowsUsageAndOnlyAdminsDeleteOldFiles(): void
    {
        $ids = $this->publishBasicSite();
        $first = (int)$this->changesets->create('v1', null, $this->author)->get('id');
        $v1 = $this->media->upload($first, 'shot', $this->pngFile(1200, 800), null, ['alt' => 'One'], $this->author);
        $this->media->upload($first, 'spare', $this->pngFile(300, 200), null, ['alt' => 'Spare'], $this->author);
        $this->changesets->savePage($first, $ids['app'], ['body' => "![](media:shot)\n"], $this->author);
        $this->publisher->publish($first, null);
        $second = (int)$this->changesets->create('v2', null, $this->author)->get('id');
        $this->media->upload($second, 'shot', $this->pngFile(900, 600), null, ['alt' => 'Two'], $this->author);
        $this->publisher->publish($second, null);

        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/library?unused=1');
        $this->assertResponseOk();
        $this->assertResponseContains('media:spare');
        $this->assertResponseNotContains('media:shot');

        $this->admin();
        $this->get('/admin/library/shot');
        $this->assertResponseContains('/apps/example-app/');
        $this->assertResponseNotContains('Delete file', 'editors see no delete button');

        // The library's media service writes to DATA; the version row is what matters here.
        $this->admin();
        $this->post('/admin/library/shot/versions/' . $v1['version_id'] . '/delete');
        $versions = FactoryLocator::get('Table')->get('MediaVersions');
        $this->assertNull($versions->get($v1['version_id'])->get('purged'), 'editors can\'t delete files');

        $this->signIn('admin');
        $this->admin();
        $this->get('/admin/library/shot');
        $this->assertResponseContains('Delete file');
        $this->admin();
        $this->post('/admin/library/shot/versions/' . $v1['version_id'] . '/delete');
        $this->assertRedirect('/admin/library/shot');
        $this->assertNotNull($versions->get($v1['version_id'])->get('purged'));
    }

    public function testDragAndDropArrangesPagesWithOnlyRealMoves(): void
    {
        $ids = $this->publishBasicSite();
        $extra = (int)$this->changesets->create('More', null, $this->author)->get('id');
        $about = $this->changesets->savePage($extra, null, [
            'title' => 'About', 'slug' => 'about', 'body' => 'About.', 'meta_description' => 'About',
        ], $this->author)['node_id'];
        $this->publisher->publish($extra, null);

        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages');
        $this->assertResponseContains('data-id="' . $ids['app'] . '"');
        $this->assertResponseContains('/js/admin/tree.js');

        // About dragged to the top of the top level.
        $live = (new SiteStateFactory())->published();
        $top = array_map(fn($n) => $n->id, $live->children(null));
        $order = array_values(array_merge([$about], array_diff($top, [$about])));
        $this->admin();
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->post('/admin/pages/arrange', ['parent_id' => '', 'order' => $order]);
        $this->assertResponseOk();
        $moves = FactoryLocator::get('Table')->get('ChangesetItems')->find()->where(['kind' => 'move'])->all()->toList();
        $this->assertCount(1, $moves, 'only the dragged page moves');
        $this->assertSame($about, (int)$moves[0]->get('target_id'));

        // Dragging it back where it was leaves nothing to publish (same changeset: test
        // requests don't carry the session over by themselves).
        $this->session(['Imprimatur' => ['changeset' => (int)$moves[0]->get('changeset_id')]]);
        $this->admin();
        $this->post('/admin/pages/arrange', ['parent_id' => '', 'order' => $top]);
        $this->assertSame(0, FactoryLocator::get('Table')->get('ChangesetItems')->find()->where(['kind' => 'move'])->count());

        // A page can't go under its own subpage.
        $this->admin();
        $this->post('/admin/pages/arrange', ['parent_id' => (string)$ids['app'], 'order' => [$ids['apps']]]);
        $this->assertResponseCode(422);
        $this->assertResponseContains('under itself');
    }

    public function testMenuEditorLoadsOverTheTextForm(): void
    {
        $this->publishBasicSite();
        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/menus/main');
        $this->assertResponseOk();
        $this->assertResponseContains('id="menu-builder"');
        $this->assertResponseContains('/js/admin/menu-editor.js');
        $this->assertResponseContains('Apps | page:');
    }

    public function testPageFormHandsTheEditorItsContext(): void
    {
        $ids = $this->publishBasicSite();
        $this->signIn('editor');
        $this->admin();
        $this->get('/admin/pages/' . $ids['app']);
        $this->assertResponseOk();
        $built = is_file(WWW_ROOT . 'js/admin/editor/editor.js');
        if (!$built) {
            // Without the bundle (a checkout that hasn't run npm run build) the textarea stays.
            $this->assertResponseNotContains('data-editor=');
            $this->markTestSkipped('The editor bundle isn\'t built here (npm run build in editor/).');
        }
        $this->assertResponseContains('/js/admin/editor/editor.js');
        preg_match('/data-editor="([^"]*)"/', (string)$this->_response->getBody(), $m);
        $context = json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES), true);
        $this->assertArrayHasKey('callout', $context['components']);
        $this->assertContains(['id' => $ids['app'], 'title' => 'Example App', 'path' => '/apps/example-app/'], $context['pages']);
    }

    public function testAdminCannotChangeOwnRole(): void
    {
        $me = $this->signIn('admin');
        $this->admin();
        $this->post('/admin/people/' . $me->get('id') . '/update', ['do' => 'role', 'role' => 'editor']);
        $this->assertSame('admin', FactoryLocator::get('Table')->get('CakeDC/Users.Users')->get($me->get('id'))->get('role'));
    }

    public function testChangesetReviewShowsDiffAndChecks(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Review me', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['app'], ['body' => "Swim club software.\n\n[TO CONFIRM: pricing]"], $this->author);

        $this->signIn('publisher');
        $this->admin();
        $this->get("/admin/changesets/$cs");
        $this->assertResponseOk();
        $this->assertResponseContains('Still to confirm: pricing');
        $this->assertResponseContains('<span class="add">+ [TO CONFIRM: pricing]</span>');
        $this->assertResponseContains('disabled title="Fix the errors first"');
    }

    public function testSetupLinkCreatesFirstAdminOnce(): void
    {
        $setup = new SetupService($this->data);
        $link = (string)$setup->link();
        $this->assertStringStartsWith('https://admin.example.test/admin/setup/', $link);
        $token = substr($link, strrpos($link, '/') + 1);
        $this->assertTrue($setup->valid($token));
        $this->assertFalse($setup->valid(str_repeat('0', 64)));

        $errors = $setup->createAdmin($token, [
            'username' => 'first', 'email' => 'first@example.test',
            'password' => 'long enough password', 'password_confirm' => 'long enough password',
        ]);
        $this->assertSame([], $errors);
        $user = FactoryLocator::get('Table')->get('CakeDC/Users.Users')->find()->where(['username' => 'first'])->firstOrFail();
        $this->assertSame('admin', $user->get('role'));
        $this->assertFalse($setup->valid($token), 'single use');
        $this->assertNull($setup->link(), 'no link once an account exists');
    }
}
