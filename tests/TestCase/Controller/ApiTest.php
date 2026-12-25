<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Service\BotService;
use App\Service\SettingsService;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\TestSuite\IntegrationTestTrait;
use Laminas\Diactoros\UploadedFile;

/**
 * The agent API over HTTP.
 */
class ApiTest extends ContentTestCase
{
    use IntegrationTestTrait;

    private string $token;

    protected function setUp(): void
    {
        parent::setUp();
        FactoryLocator::get('Table')->get('Bots')->deleteAll([]);
        FactoryLocator::get('Table')->get('AuditLog')->deleteAll([]);
        Configure::write('Imprimatur.adminUrl', 'https://admin.example.test');
        Configure::write('Imprimatur.siteUrl', 'https://www.example.test');
        Configure::write('Imprimatur.adminAllowedNetworks', ['192.168.50.0/24']);
        $this->token = (new BotService())->create('content-agent')['token'];
    }

    private function api(?string $token = null, string $door = 'admin', bool $json = true): void
    {
        $this->_request = [];
        $this->configRequest([
            'environment' => [
                'IMPRIMATUR_DOOR' => $door,
                'REMOTE_ADDR' => '192.168.50.30',
                'HTTP_HOST' => $door === 'admin' ? 'admin.example.test' : 'www.example.test',
            ],
            'headers' => [
                'Authorization' => 'Bearer ' . ($token ?? $this->token),
                'Accept' => 'application/json',
                'Content-Type' => $json ? 'application/json' : 'multipart/form-data',
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(): array
    {
        return (array)json_decode((string)$this->_response?->getBody(), true);
    }

    public function testTokenRequired(): void
    {
        $this->api('imp_' . str_repeat('0', 48));
        $this->get('/api/site');
        $this->assertResponseCode(401);
    }

    public function testApiDoesNotExistOnPublicDoor(): void
    {
        $this->api(null, 'public');
        $this->get('/api/site');
        $this->assertResponseCode(404);
    }

    public function testRevokedTokenStopsWorking(): void
    {
        $bot = FactoryLocator::get('Table')->get('Bots')->find()->firstOrFail();
        (new BotService())->revoke((int)$bot->get('id'));
        $this->api();
        $this->get('/api/site');
        $this->assertResponseCode(401);
    }

    public function testSiteDescribesPagesAndRules(): void
    {
        FactoryLocator::get('Table')->get('PaymentPrices')->deleteAll([]);
        $ids = $this->publishBasicSite();
        $this->api();
        $this->get('/api/site');
        $this->assertResponseOk();
        $body = $this->body();
        $this->assertSame('/apps/example-app/', array_column($body['pages'], 'path', 'id')[$ids['app']]);
        $this->assertArrayHasKey('hero', $body['components']);
        $this->assertNotEmpty($body['rules']);
        $this->assertSame(['type' => 'link', 'required' => true], $body['components']['contact-form']['attributes']['privacy']);
        $this->assertNotEmpty(preg_grep('/official badge.*image="media:/', $body['rules']), 'the rules say how to show a store badge');
        $this->assertNotEmpty(preg_grep('/::contact-form/', $body['rules']), 'the rules say how to add a contact form');
        $this->assertNotEmpty(preg_grep('/::video\[.*src="media:.*poster="media:.*MP4/', $body['rules']), 'the rules say how to show a video');
        $this->assertSame(['type' => 'media'], $body['components']['hero']['attributes']['icon']);
        $this->assertSame(['type' => 'flag'], $body['components']['button']['attributes']['disabled']);
        $this->assertSame('disabled', $body['components']['button']['attributes']['href']['requiredUnless']);
        $this->assertNotEmpty(preg_grep('/app \(product\) page.*## Features.*## Screenshots.*## Requirements.*## Privacy/', $body['rules']), 'the rules give the product page structure');
        $this->assertSame(['type' => 'price', 'required' => true], $body['components']['payment']['attributes']['price']);
        $this->assertSame([], $body['prices'], 'no prices until an Admin adds them');
        $this->assertFalse($body['payments_ready']);
        $this->assertFalse($body['payments_enabled'], 'off until an Admin turns them on in Settings');
        $this->assertNotEmpty(preg_grep('/::payment\[.*never write an amount/', $body['rules']), 'the rules say how to add a payment button');
        // Page patterns to start from.
        $this->assertSame('landing', $body['patterns']['product']['layout']);
        $this->assertStringStartsWith(':::hero{icon=', $body['patterns']['product']['markdown']);
        // The theme's layouts, with what each is for, so an agent can choose one.
        $this->assertSame(['default', 'landing', 'manual', 'article', 'wide'], $body['theme']['layouts']);
        $this->assertSame($body['theme']['layouts'], array_keys($body['theme']['layout_descriptions']));
        $this->assertStringContainsString('hero', $body['theme']['layout_descriptions']['landing']);

        $this->api();
        $this->get('/api/nodes/' . $ids['app']);
        $this->assertSame('Swim club software.', $this->body()['body']);
    }

    public function testBotBuildsAChangesetButCannotPublish(): void
    {
        $ids = $this->publishBasicSite();

        $this->api();
        $this->post('/api/changesets', json_encode(['title' => 'Example App page refresh']));
        $this->assertResponseCode(201);
        $cs = (int)$this->body()['id'];
        $this->assertSame("https://admin.example.test/admin/preview/$cs/", $this->body()['preview_url']);

        $this->api();
        $this->put("/api/changesets/$cs/nodes/" . $ids['app'], json_encode(['body' => "Updated by a bot.\n\n![](media:example-app-shot)"]));
        $this->assertResponseOk();
        $this->assertSame('/apps/example-app/', $this->body()['path']);

        $this->api();
        $this->post("/api/changesets/$cs/nodes", json_encode([
            'title' => 'Pricing', 'slug' => 'pricing', 'parent_id' => $ids['app'], 'body' => 'Prices.', 'meta_description' => 'Pricing',
        ]));
        $this->assertResponseCode(201);
        $this->assertSame('/apps/example-app/pricing/', $this->body()['path']);

        $this->api(json: false);
        $this->post("/api/changesets/$cs/media", [
            'name' => 'example-app-shot',
            'alt' => 'The calendar screen',
            'file' => new UploadedFile($this->pngFile(), (int)filesize($this->pngFile()), UPLOAD_ERR_OK, 'shot.png', 'image/png'),
        ]);
        $this->assertResponseCode(201);

        $this->api();
        $this->get("/api/changesets/$cs");
        $view = $this->body();
        $this->assertCount(3, $view['items']);
        $this->assertSame([], array_filter($view['checks'], fn($c) => $c['level'] === 'error'), json_encode($view['checks']) ?: '');

        $this->api();
        $this->post("/api/changesets/$cs/publish");
        $this->assertResponseCode(404);

        $this->api();
        $this->post("/api/changesets/$cs/submit");
        $this->assertResponseOk();
        $this->assertSame('in_review', $this->body()['state']);

        $this->assertSame('Swim club software.', (new SiteStateFactory())->published()->node($ids['app'])?->body, 'nothing is live');
        $actions = FactoryLocator::get('Table')->get('AuditLog')->find('list', valueField: 'action')->orderBy(['id' => 'ASC'])->toArray();
        $this->assertSame(['changeset.create', 'page.save', 'page.create', 'media.upload', 'changeset.submit'], array_values($actions));
    }

    public function testValidationErrorsAre422WithFields(): void
    {
        $this->api();
        $this->post('/api/changesets', json_encode(['title' => 'Bad']));
        $cs = (int)$this->body()['id'];

        $this->api();
        $this->post("/api/changesets/$cs/nodes", json_encode(['title' => 'X', 'slug' => 'Not A Slug']));
        $this->assertResponseCode(422);
        $this->assertArrayHasKey('slug', $this->body()['fields']);
    }

    public function testBotWritesAPost(): void
    {
        $ids = $this->publishBasicSite();
        $this->api();
        $this->post('/api/changesets', json_encode(['title' => 'News']));
        $cs = (int)$this->body()['id'];

        $post = ['type' => 'post', 'parent_id' => $ids['apps'], 'title' => 'Version 2', 'slug' => 'version-2',
            'body' => 'Out now.', 'layout' => 'article', 'tags' => ['release'], 'meta_description' => 'Version 2'];
        $this->api();
        $this->post("/api/changesets/$cs/nodes", json_encode(['post_date' => '2 November'] + $post));
        $this->assertResponseCode(422);
        $this->assertStringContainsString('isn\'t a date and time', (string)$this->body()['error']);

        $this->api();
        $this->post("/api/changesets/$cs/nodes", json_encode(['post_date' => '2026-11-02 09:30:00'] + $post));
        $this->assertResponseCode(201);
        $id = (int)$this->body()['node_id'];
        $this->api();
        $this->get("/api/changesets/$cs/nodes/$id");
        $this->assertSame(['post', '2026-11-02 09:30:00', ['release']], [$this->body()['type'], $this->body()['post_date'], $this->body()['tags']]);
    }

    public function testBotTranslatesAPage(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $this->api();
        $this->get('/api/site');
        $this->assertSame(['en', 'fr'], $this->body()['languages']);
        $this->api();
        $this->post('/api/changesets', (string)json_encode(['title' => 'French']));
        $cs = $this->body()['id'];
        $this->api();
        $this->post("/api/changesets/$cs/nodes", (string)json_encode([
            'title' => 'Applications', 'slug' => 'applications', 'body' => 'Nos applications.',
            'translation_of' => $ids['apps'], 'language' => 'fr',
        ]));
        $this->assertResponseCode(201);
        $this->assertSame('/fr/applications/', $this->body()['path']);
        $node = $this->body()['node_id'];
        $this->api();
        $this->get("/api/changesets/$cs/nodes/$node");
        $this->assertSame(['fr', $ids['apps']], [$this->body()['language'], $this->body()['translation_of']]);
    }

    public function testBotBringsATranslationUpToDate(): void
    {
        $ids = $this->publishBasicSite();
        (new SettingsService())->set('languages', 'en, fr');
        $cs = (int)$this->changesets->create('FR', null, $this->author)->get('id');
        $french = $this->changesets->savePage($cs, null, [
            'title' => 'Applications', 'slug' => 'applications', 'translation_of' => $ids['apps'], 'language' => 'fr',
        ], $this->author)['node_id'];
        $this->publisher->publish($cs, null);
        $cs = (int)$this->changesets->create('EN', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['apps'], ['body' => 'Our three apps.'], $this->author);
        $this->publisher->publish($cs, null);

        $this->api();
        $this->get('/api/site');
        $this->assertSame([$french], array_values(array_column(array_filter($this->body()['pages'], fn(array $p): bool => $p['outdated']), 'id')));
        $this->api();
        $this->get("/api/nodes/$french");
        $this->assertSame(['body' => ['old' => 'Our apps.', 'new' => 'Our three apps.']], $this->body()['original_changes']);

        $this->api();
        $this->post('/api/changesets', (string)json_encode(['title' => 'Catch up']));
        $cs = $this->body()['id'];
        $this->api();
        $this->put("/api/changesets/$cs/nodes/$french", (string)json_encode(['body' => 'Nos trois applications.', 'matches_original' => true]));
        $this->assertResponseOk();
        $this->api();
        $this->get("/api/changesets/$cs/nodes/$french");
        $this->assertNull($this->body()['original_changes']);
    }

    public function testBotCannotTouchOtherChangesets(): void
    {
        $ids = $this->publishBasicSite();
        $human = (int)$this->changesets->create('A person\'s work', null, $this->author)->get('id');
        $other = (new BotService())->create('triage-bot')['token'];

        $this->api($other);
        $this->post('/api/changesets', json_encode(['title' => 'Triage']));
        $botChangeset = (int)$this->body()['id'];

        foreach ([$human, $botChangeset] as $cs) {
            $this->api();
            $this->put("/api/changesets/$cs/nodes/" . $ids['app'], json_encode(['body' => 'Sneaky']));
            $this->assertResponseCode(404, "changeset $cs");
        }
    }
}
