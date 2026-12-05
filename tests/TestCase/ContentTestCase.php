<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Service\Author;
use App\Service\ChangesetService;
use App\Service\MediaService;
use App\Service\PageCacheService;
use App\Service\PublishService;
use Cake\Datasource\FactoryLocator;
use Cake\TestSuite\TestCase;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Base for tests that build content: empties the content tables before each test and offers
 * the services wired to a per-test data directory.
 */
abstract class ContentTestCase extends TestCase
{
    protected const TABLES = [
        'ChangesetItems', 'Changesets', 'Publishes', 'Redirects', 'Revisions', 'Nodes',
        'MediaVersions', 'MediaAssets', 'MenuRevisions', 'Menus', 'Settings',
    ];

    protected string $data;
    protected ChangesetService $changesets;
    protected MediaService $media;
    protected PageCacheService $cache;
    protected PublishService $publisher;
    protected Author $author;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (static::TABLES as $table) {
            FactoryLocator::get('Table')->get($table)->deleteAll([]);
        }
        $this->data = TMP . 'content-test-' . bin2hex(random_bytes(4));
        mkdir($this->data . '/media', 0770, true);
        mkdir($this->data . '/cache', 0770, true);

        $this->changesets = new ChangesetService();
        $this->media = new MediaService($this->data . '/media', $this->changesets);
        $this->cache = new PageCacheService($this->data . '/cache');
        $this->publisher = new PublishService($this->changesets, pageCache: $this->cache, media: $this->media);
        $this->author = Author::system();
    }

    protected function tearDown(): void
    {
        $this->removeDir($this->data);
        parent::tearDown();
    }

    /**
     * Creates and publishes a home page and an "Apps" section with one app page.
     *
     * @return array{home: int, apps: int, app: int}
     */
    protected function publishBasicSite(): array
    {
        $cs = (int)$this->changesets->create('Initial site', null, $this->author)->get('id');
        $home = $this->changesets->savePage($cs, null, [
            'title' => 'Home', 'slug' => 'home', 'body' => "Welcome.\n", 'meta_description' => 'Home page',
        ], $this->author)['node_id'];
        $apps = $this->changesets->savePage($cs, null, [
            'title' => 'Apps', 'slug' => 'apps', 'body' => 'Our apps.', 'meta_description' => 'Apps',
        ], $this->author)['node_id'];
        $app = $this->changesets->savePage($cs, null, [
            'title' => 'Example App', 'slug' => 'example-app', 'parent_id' => $apps, 'body' => 'Swim club software.',
            'meta_description' => 'Example App',
        ], $this->author)['node_id'];
        $this->changesets->setMenu($cs, 'main', [['label' => 'Apps', 'node_id' => $apps]], $this->author);
        $this->publisher->publish($cs, null);

        return ['home' => $home, 'apps' => $apps, 'app' => $app];
    }

    /**
     * A small PNG file on disk.
     */
    protected function pngFile(int $width = 1200, int $height = 800): string
    {
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, (int)imagecolorallocate($image, 30, 110, 235));
        $file = $this->data . '/upload-' . bin2hex(random_bytes(3)) . '.png';
        imagepng($image, $file);

        return $file;
    }

    private function removeDir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        $items = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($items as $item) {
            $item->isDir() && !$item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }
        rmdir($dir);
    }
}
