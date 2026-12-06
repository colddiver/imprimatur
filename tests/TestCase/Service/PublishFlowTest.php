<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Map\StaticMap;
use App\Service\Author;
use App\Service\ChangesetException;
use App\Service\ChangesetReview;
use App\Service\CheckRunner;
use App\Service\SettingsService;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Datasource\FactoryLocator;

class PublishFlowTest extends ContentTestCase
{
    public function testPublishMakesPagesLiveAndWritesTheCache(): void
    {
        $ids = $this->publishBasicSite();
        $live = (new SiteStateFactory())->published();

        $this->assertSame('/', $live->path($ids['home']));
        $this->assertSame('/apps/', $live->path($ids['apps']));
        $this->assertSame('/apps/example-app/', $live->path($ids['app']));
        $this->assertEquals([['label' => 'Apps', 'node_id' => $ids['apps']]], $live->menu('main'));

        $index = $this->data . '/cache/site/index.html';
        $this->assertFileExists($index);
        $this->assertStringContainsString('Welcome.', (string)file_get_contents($index));
        $app = (string)file_get_contents($this->data . '/cache/site/apps/example-app/index.html');
        $this->assertStringContainsString('<h1 class="page-title">Example App</h1>', $app);
        $this->assertStringContainsString('href="/apps/"', $app, 'menu and breadcrumbs link to the section');
        $this->assertFileExists($this->data . '/cache/site/404.html');
        // The theme's server error page, for nginx to serve when PHP doesn't answer.
        $error = (string)file_get_contents($this->data . '/cache/site/50x.html');
        $this->assertStringContainsString('class="site-header"', $error);
        $this->assertStringContainsString('Something went wrong on our side', $error);
        $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $error);
    }

    public function testPublishDeletesMapImagesNoPageUsedForAWeek(): void
    {
        $maps = $this->data . '/cache/maps';
        mkdir($maps, 0770, true);
        file_put_contents($maps . '/' . str_repeat('a', 64) . '.webp', 'x');
        touch($maps . '/' . str_repeat('a', 64) . '.webp', time() - StaticMap::KEEP_UNUSED - 60);
        file_put_contents($maps . '/' . str_repeat('b', 64) . '.webp', 'x');

        $this->publishBasicSite();
        $this->assertFileDoesNotExist($maps . '/' . str_repeat('a', 64) . '.webp');
        $this->assertFileExists($maps . '/' . str_repeat('b', 64) . '.webp');
    }

    public function testChangesetDoesNotTouchTheLiveSiteUntilPublished(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['app'], ['body' => 'New text.'], $this->author);

        $factory = new SiteStateFactory();
        $this->assertSame('Swim club software.', $factory->published()->node($ids['app'])?->body);
        $preview = $factory->forChangeset($cs);
        $this->assertSame('New text.', $preview->node($ids['app'])?->body);
        $this->assertSame('Example App', $preview->node($ids['app'])?->title, 'fields left out keep their value');

        $this->publisher->publish($cs, null);
        $this->assertSame('New text.', $factory->published()->node($ids['app'])?->body);
    }

    public function testEditingTwiceKeepsOneItemAndTheOriginalBase(): void
    {
        $ids = $this->publishBasicSite();
        $baseline = FactoryLocator::get('Table')->get('Nodes')->get($ids['app'])->get('published_revision_id');
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['app'], ['body' => 'One'], $this->author);
        $second = $this->changesets->savePage($cs, $ids['app'], ['body' => 'Two'], $this->author);

        $items = FactoryLocator::get('Table')->get('ChangesetItems')->find()->where(['changeset_id' => $cs])->all()->toList();
        $this->assertCount(1, $items);
        $this->assertSame($second['revision_id'], $items[0]->get('payload')['revision_id']);
        $this->assertSame($baseline, $items[0]->get('payload')['base_revision_id']);
    }

    public function testOwnChangesetsCanRequireAnotherPublisher(): void
    {
        $settings = new SettingsService();
        $settings->set('publish_by_other', '1');
        $alice = Author::user('11111111-1111-1111-1111-111111111111');
        $own = (int)$this->changesets->create('Mine', null, $alice)->get('id');
        $this->changesets->savePage($own, null, ['title' => 'A', 'slug' => 'a', 'body' => 'A.', 'meta_description' => 'A'], $alice);

        try {
            $this->publisher->publish($own, (string)$alice->id);
            $this->fail('the author published their own changeset');
        } catch (ChangesetException $e) {
            $this->assertStringContainsString('someone else', $e->getMessage());
        }
        $this->publisher->publish($own, '22222222-2222-2222-2222-222222222222');

        // A bot's changeset: any publisher.
        $bot = (int)$this->changesets->create('Bot', null, Author::bot(7))->get('id');
        $this->changesets->savePage($bot, null, ['title' => 'B', 'slug' => 'b', 'body' => 'B.', 'meta_description' => 'B'], Author::bot(7));
        $this->publisher->publish($bot, (string)$alice->id);

        // Off (the default): the author may publish.
        $settings->set('publish_by_other', '');
        $again = (int)$this->changesets->create('Mine again', null, $alice)->get('id');
        $this->changesets->savePage($again, null, ['title' => 'C', 'slug' => 'c', 'body' => 'C.', 'meta_description' => 'C'], $alice);
        $this->publisher->publish($again, (string)$alice->id);
        $this->assertSame('published', $this->changesets->get($again)->get('state'));
    }

    public function testConflictBlocksPublish(): void
    {
        $ids = $this->publishBasicSite();
        $a = (int)$this->changesets->create('A', null, $this->author)->get('id');
        $b = (int)$this->changesets->create('B', null, $this->author)->get('id');
        $this->changesets->savePage($a, $ids['app'], ['body' => 'From A'], $this->author);
        $this->changesets->savePage($b, $ids['app'], ['body' => 'From B'], $this->author);
        $this->publisher->publish($a, null);

        try {
            $this->publisher->publish($b, null);
            $this->fail('B should conflict');
        } catch (ChangesetException $e) {
            $messages = array_column($e->errors['checks'], 'message');
            $this->assertNotEmpty(array_filter($messages, fn($m) => str_contains($m, 'Conflict')));
        }
        $this->assertSame('From A', (new SiteStateFactory())->published()->node($ids['app'])?->body);
    }

    public function testReviewerKeepsTheChangesetsVersionInAConflict(): void
    {
        $ids = $this->publishBasicSite();
        $a = (int)$this->changesets->create('A', null, $this->author)->get('id');
        $b = (int)$this->changesets->create('B', null, $this->author)->get('id');
        $this->changesets->savePage($a, $ids['app'], ['body' => 'From A'], $this->author);
        $this->changesets->savePage($b, $ids['app'], ['body' => 'From B'], $this->author);
        $this->publisher->publish($a, null);

        $review = (new ChangesetReview())->items($b);
        $this->assertStringContainsString('another changeset published', $review[0]['conflict']['message']);
        $this->assertContains(['op' => 'add', 'line' => 'From A'], $review[0]['conflict']['diff'], 'shows what A changed');

        $this->changesets->resolveConflict($b, $review[0]['id'], 'mine');
        $this->assertArrayNotHasKey('conflict', (new ChangesetReview())->items($b)[0]);
        $this->publisher->publish($b, null);
        $this->assertSame('From B', (new SiteStateFactory())->published()->node($ids['app'])?->body);
    }

    public function testReviewerKeepsTheLiveVersionInAConflict(): void
    {
        $ids = $this->publishBasicSite();
        $a = (int)$this->changesets->create('A', null, $this->author)->get('id');
        $b = (int)$this->changesets->create('B', null, $this->author)->get('id');
        $this->changesets->savePage($a, $ids['app'], ['body' => 'From A'], $this->author);
        $this->changesets->savePage($b, $ids['app'], ['body' => 'From B'], $this->author);
        $this->changesets->savePage($b, $ids['home'], ['body' => 'Home from B'], $this->author);
        $this->publisher->publish($a, null);

        $conflicted = array_values(array_filter((new ChangesetReview())->items($b), fn($i) => isset($i['conflict'])));
        $this->assertCount(1, $conflicted);
        $this->changesets->resolveConflict($b, $conflicted[0]['id'], 'live');
        $this->publisher->publish($b, null);
        $live = (new SiteStateFactory())->published();
        $this->assertSame('From A', $live->node($ids['app'])?->body);
        $this->assertSame('Home from B', $live->node($ids['home'])?->body);
    }

    public function testRenderedDiffComparesBlocks(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['apps'], [
            'body' => "Our apps.\n\n## New section\n\n:::callout{variant=tip}\nA tip.\n:::\n\n<script>alert(1)</script>\n",
        ], $this->author);

        $rendered = (new ChangesetReview())->items($cs)[0]['rendered'];
        $byOp = [];
        foreach ($rendered as $block) {
            $byOp[$block['op']][] = $block['html'];
        }
        $this->assertSame(['<p>Our apps.</p>'], $byOp['same']);
        $added = implode('', $byOp['add']);
        $this->assertStringContainsString('New section</h2>', $added);
        $this->assertStringContainsString('<div class="review-component-name">callout <small>variant=tip</small></div>', $added);
        $this->assertStringContainsString('A tip.', $added);
        $this->assertStringNotContainsString('<script', $added, 'raw HTML stays escaped');
    }

    public function testRenameCreatesRedirect(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Rename', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['apps'], ['slug' => 'software'], $this->author);
        $this->publisher->publish($cs, null);

        $redirects = FactoryLocator::get('Table')->get('Redirects')
            ->find('list', keyField: 'from_path', valueField: 'node_id')->toArray();
        $this->assertSame($ids['apps'], $redirects['/apps/'] ?? null);
        $this->assertSame($ids['app'], $redirects['/apps/example-app/'] ?? null, 'subpages are redirected too');
        $this->assertSame('/software/example-app/', (new SiteStateFactory())->published()->path($ids['app']));
    }

    public function testMoveAndCycleProtection(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Move', null, $this->author)->get('id');
        $this->changesets->move($cs, $ids['app'], null, 50);
        $this->assertSame('/example-app/', (new SiteStateFactory())->forChangeset($cs)->path($ids['app']));

        $this->expectException(ChangesetException::class);
        $cs2 = (int)$this->changesets->create('Cycle', null, $this->author)->get('id');
        $this->changesets->move($cs2, $ids['apps'], $ids['app'], 10);
    }

    public function testDeleteThenRevertBringsPagesBack(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Remove apps', null, $this->author)->get('id');
        $this->changesets->deletePage($cs, $ids['apps']);
        $publishId = $this->publisher->publish($cs, null);

        $live = (new SiteStateFactory())->published();
        $this->assertNull($live->path($ids['apps']));
        $this->assertNull($live->path($ids['app']), 'subpages go with their parent');

        $revert = $this->publisher->revert($publishId, $this->author);
        $this->publisher->publish($revert, null);
        $this->assertSame('/apps/example-app/', (new SiteStateFactory())->published()->path($ids['app']));
    }

    public function testRevertRestoresPreviousContent(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Edit', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['home'], ['body' => 'Changed.'], $this->author);
        $publishId = $this->publisher->publish($cs, null);

        $revert = $this->publisher->revert($publishId, $this->author);
        $this->publisher->publish($revert, null);
        $this->assertSame("Welcome.\n", (new SiteStateFactory())->published()->node($ids['home'])?->body);
    }

    public function testChecksBlockBrokenContent(): void
    {
        $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Broken', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, [
            'title' => 'Broken', 'slug' => 'broken',
            'body' => "[x](page:9999)\n\n![](media:nope)\n\n:::mystery\nx\n:::\n\n[TO CONFIRM: price]",
        ], $this->author);

        try {
            $this->publisher->publish($cs, null);
            $this->fail('expected the checks to block publishing');
        } catch (ChangesetException $e) {
            $messages = implode("\n", array_column($e->errors['checks'], 'message'));
            $this->assertStringContainsString('page 9999', $messages);
            $this->assertStringContainsString('Media "nope"', $messages);
            $this->assertStringContainsString('Unknown component "mystery"', $messages);
            $this->assertStringContainsString('Still to confirm: price', $messages);
        }
    }

    public function testAProductPageThatDriftsFromItsPatternIsWarnedAbout(): void
    {
        $this->publishBasicSite();
        $cs = (int)$this->changesets->create('App', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, [
            'title' => 'Tide App', 'slug' => 'tide-app', 'layout' => 'landing',
            'body' => ":::hero{icon=\"media:tide-icon\"}\n# Tide App\n\n::button[Download on the App Store]{disabled}\n:::\n\n## Features\n\nText.\n",
        ], $this->author);

        $checks = (new CheckRunner())->run($cs);
        $warnings = array_column(array_filter($checks, fn(array $c): bool => $c['level'] === 'warning'), 'message');
        $this->assertContains('App or product page: "## Features" should hold one card per feature.', $warnings);
        $this->assertContains('App or product page: "## Requirements" is missing (a short list); an App Store app needs it.', $warnings);
    }

    public function testDuplicatePathIsAnError(): void
    {
        $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Dup', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, ['title' => 'Apps again', 'slug' => 'apps', 'body' => 'x'], $this->author);

        $this->expectException(ChangesetException::class);
        $this->publisher->publish($cs, null);
    }

    public function testInvalidSlugIsRejected(): void
    {
        $cs = (int)$this->changesets->create('Bad', null, $this->author)->get('id');
        try {
            $this->changesets->savePage($cs, null, ['title' => 'X', 'slug' => 'Bad Slug!', 'body' => ''], $this->author);
            $this->fail('expected a validation error');
        } catch (ChangesetException $e) {
            $this->assertArrayHasKey('slug', $e->errors);
        }
    }

    public function testPublishedChangesetIsClosed(): void
    {
        $this->publishBasicSite();
        $cs = (int)FactoryLocator::get('Table')->get('Changesets')->find()->first()?->get('id');
        $this->expectException(ChangesetException::class);
        $this->changesets->savePage($cs, null, ['title' => 'Late', 'slug' => 'late'], $this->author);
    }

    public function testMediaIsPrivateUntilPublished(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('Screenshot', null, $this->author)->get('id');
        $upload = $this->media->upload($cs, 'example-app-home', $this->pngFile(), 'home.png', ['alt' => 'The home screen'], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:example-app-home)\n"], $this->author);

        $public = $this->data . '/media/public/' . $upload['sha256'];
        $this->assertDirectoryDoesNotExist($public, 'not public before publishing');
        $this->assertFileExists($this->media->storedPath($upload['sha256'], 'png'));

        $preview = (new SiteStateFactory())->forChangeset($cs);
        $this->assertTrue($preview->media('example-app-home')?->draft);

        $this->publisher->publish($cs, null);
        $this->assertFileExists($public . '/example-app-home.png');
        $this->assertFileExists($public . '/example-app-home-960.webp');
        $this->assertFileDoesNotExist($public . '/example-app-home-1600.webp', 'no variant wider than the original');
        $html = (string)file_get_contents($this->data . '/cache/site/apps/example-app/index.html');
        $this->assertStringContainsString('/m/' . $upload['sha256'] . '/example-app-home.png', $html);
        $this->assertStringContainsString('alt="The home screen"', $html);
    }

    public function testMediaUploadRejectsOtherTypes(): void
    {
        $cs = (int)$this->changesets->create('Bad file', null, $this->author)->get('id');
        $file = $this->data . '/evil.png';
        file_put_contents($file, "<?php echo 'hi';");

        $this->expectException(ChangesetException::class);
        $this->media->upload($cs, 'evil', $file, 'evil.png', [], $this->author);
    }

    public function testImageWithoutAltBlocksPublish(): void
    {
        $ids = $this->publishBasicSite();
        $cs = (int)$this->changesets->create('No alt', null, $this->author)->get('id');
        $this->media->upload($cs, 'no-alt', $this->pngFile(), null, [], $this->author);
        $this->changesets->savePage($cs, $ids['app'], ['body' => "![](media:no-alt)\n"], $this->author);

        $this->expectException(ChangesetException::class);
        $this->publisher->publish($cs, null);
    }
}
