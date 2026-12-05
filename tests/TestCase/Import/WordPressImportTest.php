<?php
declare(strict_types=1);

namespace App\Test\TestCase\Import;

use App\Import\WordPress\Importer;
use App\Import\WordPress\ImportFile;
use App\Import\WordPress\WxrReader;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Datasource\FactoryLocator;
use RuntimeException;

class WordPressImportTest extends ContentTestCase
{
    /**
     * @var list<string>
     */
    private array $downloaded = [];

    /**
     * @param array<string, string> $sameAs URL => another URL whose file it serves (same bytes).
     * @param list<string> $missing URLs that answer 404.
     */
    private function importer(array $sameAs = [], array $missing = []): Importer
    {
        return new Importer($this->changesets, $this->media, function (string $url) use ($sameAs, $missing): ?string {
            $this->downloaded[] = $url;
            if (in_array($url, $missing, true)) {
                return null;
            }
            // A different file for each address (so they don't count as the same content),
            // except where the test says two addresses serve the same file.
            $width = 1000 + crc32($sameAs[$url] ?? $url) % 500;

            return $this->pngFile($width, 800);
        });
    }

    /**
     * @param list<string> $html One page each.
     * @return array{site: string, pages: list<array<string, mixed>>, menus: list<array<string, mixed>>}
     */
    private function site(array $html): array
    {
        $pages = [];
        foreach ($html as $i => $body) {
            $pages[] = ['id' => $i + 1, 'title' => "Page $i", 'slug' => "page-$i", 'link' => "https://www.example.test/page-$i/", 'html' => $body, 'parent' => 0, 'order' => $i];
        }

        return ['site' => 'https://www.example.test', 'pages' => $pages, 'menus' => []];
    }

    /**
     * @return list<string> The body of each imported page.
     */
    private function bodies(int $changesetId): array
    {
        $state = (new SiteStateFactory())->forChangeset($changesetId);

        return array_values(array_map(fn($node): string => $node->body, $state->visibleNodes()));
    }

    public function testOneImageUnderSeveralAddressesIsImportedOnce(): void
    {
        $up = 'wp-content/uploads/2025/03';
        $result = $this->importer()->import($this->site([
            "<p><img src=\"https://www.example.test/$up/1024-300x300.png\" alt=\"SwimDad app icon\"></p>",
            "<p><img src=\"https://www.example.test/$up/1024.png\" alt=\"SwimDad app icon\"></p>",
            "<p><img src=\"http://example.test/$up/1024-150x150.png\" alt=\"SwimDad app icon\"></p>",
        ]), $this->author);

        $this->assertSame(1, $result['media']);
        foreach ($this->bodies($result['changeset_id']) as $body) {
            $this->assertStringContainsString('(media:1024)', $body);
        }
        $this->assertSame(["https://www.example.test/$up/1024.png"], $this->downloaded, 'the full-size original, once');
    }

    public function testFallsBackToTheSizeThePageUsedWhenTheOriginalIsGone(): void
    {
        $up = 'https://www.example.test/wp-content/uploads/2025/03';
        $result = $this->importer([], ["$up/shot.png"])->import($this->site([
            "<p><img src=\"$up/shot-600x400.png\" alt=\"Shot\"></p>",
        ]), $this->author);

        $this->assertSame(1, $result['media']);
        $this->assertSame(["$up/shot.png", "$up/shot-600x400.png"], $this->downloaded);
        $this->assertStringContainsString('(media:shot)', $this->bodies($result['changeset_id'])[0]);
    }

    public function testTheSameFileUploadedTwiceIsOneImage(): void
    {
        $a = 'https://www.example.test/wp-content/uploads/2025/03/adding-swimmers.png';
        $b = 'https://www.example.test/wp-content/uploads/2025/06/adding-swimmers-1.png';
        $result = $this->importer([$b => $a])->import($this->site([
            "<p><img src=\"$a\" alt=\"Add swimmers\"></p>",
            "<p><img src=\"$b\" alt=\"Add swimmers\"></p>",
        ]), $this->author);

        $this->assertSame(1, $result['media']);
        foreach ($this->bodies($result['changeset_id']) as $body) {
            $this->assertStringContainsString('(media:adding-swimmers)', $body);
        }
    }

    public function testDifferentImagesWithTheSameNameStayApart(): void
    {
        $result = $this->importer()->import($this->site([
            '<p><img src="https://www.example.test/wp-content/uploads/2025/03/icon.png" alt="Old icon"></p>',
            '<p><img src="https://www.example.test/wp-content/uploads/2025/06/icon.png" alt="New icon"></p>',
        ]), $this->author);

        $this->assertSame(2, $result['media']);
        $bodies = implode("\n", $this->bodies($result['changeset_id']));
        $this->assertStringContainsString('(media:icon)', $bodies);
        $this->assertStringContainsString('(media:icon-2)', $bodies);
    }

    /**
     * @return array{site: string, pages: list<array<string, mixed>>, menus: list<array<string, mixed>>}
     */
    private function fixture(): array
    {
        return WxrReader::read((string)file_get_contents(TESTS . 'Fixture/wordpress/export.xml'));
    }

    public function testReaderKeepsPublishedPagesAndMenus(): void
    {
        $data = $this->fixture();
        $this->assertSame('https://www.example.test', $data['site']);
        $this->assertSame([2, 10, 91, 29], array_column($data['pages'], 'id'), 'the draft is skipped');
        $this->assertSame('primary', $data['menus'][0]['name']);
        $this->assertCount(3, $data['menus'][0]['items']);
    }

    public function testReaderRefusesEntities(): void
    {
        $this->expectException(RuntimeException::class);
        WxrReader::read('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><rss><channel>&e;</channel></rss>');
    }

    public function testImportBuildsTheSiteInOneChangeset(): void
    {
        $result = $this->importer()->import($this->fixture(), $this->author);
        $this->assertSame(4, $result['pages']);
        $this->assertSame(3, $result['media'], 'BikeMeter, plan and ride; the hotlinked image is not downloaded');

        $state = (new SiteStateFactory())->forChangeset($result['changeset_id']);
        $paths = [];
        foreach ($state->visibleNodes() as $node) {
            $paths[(string)$state->path($node->id)] = $node;
        }
        $this->assertSame(['/', '/apps/', '/apps/bikemeter/', '/about/'], array_keys($paths));
        $this->assertSame('home', $paths['/']->slug, 'the front page becomes the home page');
        $this->assertSame('Every app we make.', $paths['/apps/']->metaDescription);

        $home = $paths['/']->body;
        $this->assertStringContainsString('[BikeMeter](page:' . $paths['/apps/bikemeter/']->id . ')', $home);
        $this->assertStringContainsString('[an outside page](https://elsewhere.test/x)', $home);
        $this->assertStringContainsString('::button[About us]{href="page:' . $paths['/about/']->id . '"}', $home);

        $bike = $paths['/apps/bikemeter/']->body;
        $this->assertStringContainsString('## Bike Meter', $bike);
        $this->assertStringContainsString('![The ride screen.](media:bikemeter "The ride screen.")', $bike, 'caption as alt, size suffix dropped');
        $this->assertStringContainsString(":::gallery\n![Planning](media:plan)\n![Riding](media:ride)\n:::", $bike);
        $this->assertStringContainsString('[TO CONFIRM: embedded content from https://www.youtube.com/watch?v=abc]', $bike);
        $this->assertStringContainsString('| Feature | Free |', $bike);
        $this->assertStringContainsString('[TO CONFIRM: image https://cdn.other.test/hotlinked.png', $bike);
        $this->assertStringNotContainsString('flex-basis', $bike);
        $this->assertContains('https://www.example.test/wp-content/uploads/2026/07/BikeMeter.png', $this->downloaded, 'the largest srcset candidate');

        // assertEquals: JSON columns don't keep key order on every database.
        $this->assertEquals([
            ['label' => 'Apps', 'node_id' => $paths['/apps/']->id, 'children' => [
                ['label' => 'BikeMeter', 'node_id' => $paths['/apps/bikemeter/']->id],
            ]],
            ['label' => 'GitHub', 'url' => 'https://github.com/example'],
        ], $state->menu('main'));

        $this->assertNull((new SiteStateFactory())->published()->findByPath('/apps/'), 'nothing is live');
    }

    public function testMediaBaseRewritesDownloads(): void
    {
        $this->importer()->import($this->fixture(), $this->author, 'http://192.168.50.36:30040');
        $this->assertContains('http://192.168.50.36:30040/wp-content/uploads/2026/07/BikeMeter.png', $this->downloaded);
    }

    public function testImportedSiteCanBePublishedOnceTheMarkersAreResolved(): void
    {
        $result = $this->importer()->import($this->fixture(), $this->author);
        $cs = $result['changeset_id'];
        $state = (new SiteStateFactory())->forChangeset($cs);
        $bike = $state->findByPath('/apps/bikemeter/');
        $this->assertNotNull($bike);
        $body = (string)preg_replace('/\[TO CONFIRM:[^\]]*\]/', '', $bike->body);
        $this->changesets->savePage($cs, $bike->id, ['body' => $body], $this->author);

        $this->publisher->publish($cs, null);
        $live = (new SiteStateFactory())->published();
        $this->assertNotNull($live->findByPath('/apps/bikemeter/'));
        $html = (string)file_get_contents($this->data . '/cache/site/apps/bikemeter/index.html');
        $this->assertStringContainsString('alt="Planning"', $html);
    }

    public function testRenamedSlugGetsARedirect(): void
    {
        $data = $this->fixture();
        $data['pages'][3]['slug'] = 'About_Me';
        $result = $this->importer()->import($data, $this->author);

        $items = FactoryLocator::get('Table')->get('ChangesetItems')->find()
            ->where(['changeset_id' => $result['changeset_id'], 'kind' => 'redirect'])->all()->toList();
        $this->assertCount(1, $items);
        $this->assertSame('/about/', $items[0]->get('payload')['from_path']);
    }

    public function testJsonImportFile(): void
    {
        $data = ImportFile::read((string)json_encode([
            'site' => 'https://www.example.test',
            'pages' => [['id' => 1, 'title' => 'Hi', 'slug' => 'hi', 'link' => 'https://www.example.test/hi/', 'html' => '<p>x</p>']],
        ]));
        $this->assertSame('hi', $data['pages'][0]['slug']);
    }
}
