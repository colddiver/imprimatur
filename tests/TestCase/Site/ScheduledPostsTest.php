<?php
declare(strict_types=1);

namespace App\Test\TestCase\Site;

use App\Service\CheckRunner;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;

/**
 * Posts dated in the future: published now, on the live site from their date.
 */
class ScheduledPostsTest extends ContentTestCase
{
    private const LATER = '2999-06-01 09:00:00';

    /**
     * A News page with a post from the past and one scheduled for LATER, published together.
     *
     * @return array{news: int, past: int, later: int, changeset: int}
     */
    private function publishNews(): array
    {
        $cs = (int)$this->changesets->create('News', null, $this->author)->get('id');
        $news = $this->changesets->savePage($cs, null, [
            'title' => 'News', 'slug' => 'news', 'body' => "What's new.\n\n::posts\n", 'meta_description' => 'News',
        ], $this->author)['node_id'];
        $post = fn(string $title, string $slug, string $date): int => $this->changesets->savePage($cs, null, [
            'type' => 'post', 'parent_id' => $news, 'title' => $title, 'slug' => $slug, 'layout' => 'article',
            'body' => "The text of {$title}.\n", 'post_date' => $date, 'meta_description' => $title,
        ], $this->author)['node_id'];
        $past = $post('Version 1', 'version-1', '2026-10-01 09:00:00');
        $later = $post('Version 2', 'version-2', self::LATER);
        $this->publisher->publish($cs, null);

        return compact('news', 'past', 'later') + ['changeset' => $cs];
    }

    public function testAScheduledPostStaysOffTheLiveSiteUntilItsDate(): void
    {
        Configure::write('Imprimatur.siteUrl', 'https://www.example.com');
        try {
            $this->publishNews();
            $cache = $this->data . '/cache/site';
            $this->assertFileExists($cache . '/news/version-1/index.html');
            $this->assertFileDoesNotExist($cache . '/news/version-2/index.html');
            $this->assertStringNotContainsString('version-2', (string)file_get_contents($cache . '/news/index.html'));
            $this->assertStringNotContainsString('version-2', (string)file_get_contents($cache . '/news/feed.xml'));
            $this->assertStringNotContainsString('version-2', (string)file_get_contents($cache . '/sitemap.xml'));
            $this->assertStringNotContainsString('article-newer', (string)file_get_contents($cache . '/news/version-1/index.html'));
            // The date to wait for is kept outside what nginx serves.
            $this->assertSame(self::LATER, $this->cache->nextPost());
            $this->assertFileDoesNotExist($cache . '/next-post');

            // Before its date nothing happens; once it has come, the cache is rebuilt with the post.
            $this->assertFalse($this->cache->rebuildIfDue(now: '2999-06-01 08:59:59'));
            $this->assertTrue($this->cache->rebuildIfDue(now: self::LATER));
            $cache = $this->data . '/cache/site';
            $this->assertFileExists($cache . '/news/version-2/index.html');
            $this->assertStringContainsString('/news/version-2/', (string)file_get_contents($cache . '/news/index.html'));
            $this->assertStringContainsString('version-2', (string)file_get_contents($cache . '/news/feed.xml'));
            $this->assertNull($this->cache->nextPost(), 'nothing left to wait for');
            $this->assertFalse($this->cache->rebuildIfDue(now: '3000-01-01 00:00:00'));
        } finally {
            Configure::write('Imprimatur.siteUrl', '');
        }
    }

    public function testTheAdminSeesWhatVisitorsDoNot(): void
    {
        $ids = $this->publishNews();
        $states = new SiteStateFactory();
        $this->assertTrue($states->published()->isVisible($ids['later']), 'admin and agents see every post');
        $this->assertFalse($states->live()->isVisible($ids['later']));
        $this->assertTrue($states->live(self::LATER)->isVisible($ids['later']));
        $this->assertSame([$ids['past']], array_map(fn($n) => $n->id, $states->live()->posts($ids['news'])));
        $this->assertTrue($states->forChangeset($ids['changeset'])->isVisible($ids['later']), 'previews show it');
    }

    public function testClearingTheCacheForgetsTheDate(): void
    {
        $this->publishNews();
        $this->cache->clear();
        $this->assertNull($this->cache->nextPost());
    }

    public function testTheChecksSayWhenAndWarnAboutLinksAndMenus(): void
    {
        $ids = $this->publishNews();
        $cs = (int)$this->changesets->create('Point at it', null, $this->author)->get('id');
        $this->changesets->savePage($cs, $ids['past'], [
            'body' => "See [the next version](page:{$ids['later']}).\n",
        ], $this->author);
        $this->changesets->setMenu($cs, 'main', [['label' => 'Next', 'node_id' => $ids['later']]], $this->author);
        // The live post moved to a later date: it leaves the site until then.
        $this->changesets->savePage($cs, $ids['past'], ['post_date' => '2999-07-01 00:00:00'], $this->author);

        $warnings = [];
        foreach ((new CheckRunner(now: '2026-12-12 12:00:00'))->run($cs) as $check) {
            $this->assertNotSame('error', $check['level'], $check['message']);
            $warnings[] = $check['message'];
        }
        $all = implode("\n", $warnings);
        $this->assertStringContainsString('Scheduled post: visitors see it from 2999-07-01 00:00:00 UTC', $all);
        $this->assertStringContainsString('it disappears from the live site when this is published', $all);
        $this->assertStringContainsString('Links to Page "Version 2" (' . $ids['later'] . '), a post scheduled for ' . self::LATER, $all);
        $this->assertStringContainsString('Entry "Next" points to a post scheduled for ' . self::LATER, $all);
    }
}
