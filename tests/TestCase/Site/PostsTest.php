<?php
declare(strict_types=1);

namespace App\Test\TestCase\Site;

use App\Service\CheckRunner;
use App\Site\Feed;
use App\Site\SiteStateFactory;
use App\Test\TestCase\ContentTestCase;
use Cake\Core\Configure;

class PostsTest extends ContentTestCase
{
    /**
     * @var list<array{level: string, subject: string, message: string}>
     */
    private array $errors = [];

    /**
     * A News page listing three posts, and the home page showing the latest two tagged "release".
     *
     * @return array{news: int, first: int, second: int, third: int, home: int, changeset: int}
     */
    private function publishNews(): array
    {
        $cs = (int)$this->changesets->create('News', null, $this->author)->get('id');
        $news = $this->changesets->savePage($cs, null, [
            'title' => 'News', 'slug' => 'news', 'body' => "What's new.\n\n::posts\n", 'meta_description' => 'News',
        ], $this->author)['node_id'];
        $post = fn(string $title, string $slug, string $date, array $tags, ?string $excerpt = null): int => $this->changesets->savePage($cs, null, [
            'type' => 'post', 'parent_id' => $news, 'title' => $title, 'slug' => $slug, 'layout' => 'article',
            'body' => "The text of {$title}.\n", 'post_date' => $date, 'tags' => $tags, 'excerpt' => $excerpt,
            'meta_description' => $title,
        ], $this->author)['node_id'];
        // Created out of date order: the list goes by date.
        $second = $post('Version 2', 'version-2', '2026-11-02 09:00:00', ['release'], 'Faster & smaller.');
        $first = $post('Version 1', 'version-1', '2026-10-01 09:00:00', ['release', 'iOS']);
        $third = $post('Open day', 'open-day', '2026-12-01 18:30:00', ['club']);
        $home = $this->changesets->savePage($cs, null, [
            'title' => 'Home', 'slug' => 'home', 'meta_description' => 'Home',
            'body' => "Welcome.\n\n::posts{from=\"page:{$news}\" limit=2 tag=\"Release\"}\n",
        ], $this->author)['node_id'];
        $this->errors = array_values(array_filter((new CheckRunner())->run($cs), fn(array $c): bool => $c['level'] === 'error'));
        $this->publisher->publish($cs, null);

        return compact('news', 'first', 'second', 'third', 'home') + ['changeset' => $cs];
    }

    public function testAPageListsItsPostsNewestFirst(): void
    {
        $this->publishNews();
        $news = (string)file_get_contents($this->data . '/cache/site/news/index.html');
        $titles = [];
        preg_match_all('/<h3 class="post-title"><a href="([^"]+)">([^<]+)</', $news, $titles);
        $this->assertSame(['/news/open-day/', '/news/version-2/', '/news/version-1/'], $titles[1]);
        $this->assertStringContainsString('<time class="post-date" datetime="2026-12-01">December 1, 2026</time>', $news);
        $this->assertStringContainsString('<p class="post-excerpt">Faster &amp; smaller.</p>', $news);
        $this->assertStringContainsString('<span class="post-tag">iOS</span>', $news);
        $this->assertStringNotContainsString('<p class="post-excerpt">Version 1</p>', $news, 'no excerpt that only repeats the title');
        // Posts aren't subpages.
        $this->assertStringNotContainsString('class="subpages', $news);

        // Elsewhere: the latest with a tag (any case), at most limit.
        $home = (string)file_get_contents($this->data . '/cache/site/index.html');
        preg_match_all('/<h3 class="post-title"><a href="([^"]+)"/', $home, $titles);
        $this->assertSame(['/news/version-2/', '/news/version-1/'], $titles[1]);

        $this->assertSame([], $this->errors, 'no errors before publishing');
    }

    public function testAPostShowsItsDateTagsAndNeighbours(): void
    {
        $this->publishNews();
        $post = (string)file_get_contents($this->data . '/cache/site/news/version-2/index.html');
        $this->assertStringContainsString('class="site-main layout-article container"', $post);
        $this->assertStringContainsString('<h1 class="page-title">Version 2</h1>', $post);
        $this->assertStringContainsString('<time class="post-date" datetime="2026-11-02">November 2, 2026</time>', $post);
        $this->assertStringContainsString('<span class="post-tag">release</span>', $post);
        $this->assertMatchesRegularExpression('#class="article-newer" href="/news/open-day/" rel="prev"><span>Newer</span>Open day</a>#', $post);
        $this->assertMatchesRegularExpression('#class="article-older" href="/news/version-1/" rel="next"><span>Older</span>Version 1</a>#', $post);
        $this->assertStringContainsString('href="/news/"', $post, 'breadcrumbs lead back to the list');

        $newest = (string)file_get_contents($this->data . '/cache/site/news/open-day/index.html');
        $this->assertStringNotContainsString('article-newer', $newest);
    }

    public function testAPageWithPostsHasAnAtomFeed(): void
    {
        Configure::write('Imprimatur.siteUrl', 'https://www.example.com');
        try {
            $ids = $this->publishNews();
        } finally {
            Configure::write('Imprimatur.siteUrl', '');
        }
        $feed = (string)file_get_contents($this->data . '/cache/site/news/feed.xml');
        $news = (string)file_get_contents($this->data . '/cache/site/news/index.html');
        $post = (string)file_get_contents($this->data . '/cache/site/news/open-day/index.html');
        $xml = simplexml_load_string($feed);
        $this->assertNotFalse($xml, 'valid XML');
        $this->assertSame('News · Imprimatur', (string)$xml->title, 'with the site name');
        $this->assertSame('2026-12-01T18:30:00+00:00', (string)$xml->updated);
        $this->assertSame('https://www.example.com/news/open-day/', (string)$xml->entry[0]->id);
        $this->assertSame('Faster & smaller.', (string)$xml->entry[1]->summary);
        $this->assertSame('iOS', (string)$xml->entry[2]->category[1]['term']);
        $link = '<link rel="alternate" type="application/atom+xml" title="News · Imprimatur" href="/news/feed.xml">';
        $this->assertStringContainsString($link, $news);
        $this->assertStringContainsString($link, $post);
        // Only pages with posts have one.
        $this->assertFileDoesNotExist($this->data . '/cache/site/feed.xml');
        $state = (new SiteStateFactory())->published();
        $home = $state->node($ids['home']);
        $this->assertNotNull($home);
        $this->assertNull(Feed::atom($state, $home, 'Example', 'https://www.example.com'));
    }

    public function testAPostWithoutADateGetsTheMomentItWasWritten(): void
    {
        $cs = (int)$this->changesets->create('Post', null, $this->author)->get('id');
        $id = $this->changesets->savePage($cs, null, [
            'type' => 'post', 'title' => 'Hello', 'slug' => 'hello', 'body' => 'Hi.',
        ], $this->author)['node_id'];
        $page = $this->changesets->savePage($cs, null, ['title' => 'Page', 'slug' => 'page', 'body' => 'Hi.'], $this->author)['node_id'];
        $this->publisher->publish($cs, null);
        $state = (new SiteStateFactory())->published();
        $this->assertStringStartsWith(gmdate('Y-m-d'), (string)$state->node($id)?->postDate);
        $this->assertNull($state->node($page)?->postDate);
    }

    public function testAListOfPostsWithNothingToListWarns(): void
    {
        $cs = (int)$this->changesets->create('Blog', null, $this->author)->get('id');
        $this->changesets->savePage($cs, null, ['title' => 'Blog', 'slug' => 'blog', 'body' => "::posts\n\n::posts{from=\"page:99999\"}\n"], $this->author);
        $messages = [];
        foreach ((new CheckRunner())->run($cs) as $check) {
            $messages[$check['level']][] = $check['message'];
        }
        $this->assertStringContainsString('Page 99999 isn\'t on the site', implode("\n", $messages['error'] ?? []));
        $this->assertStringContainsString('no posts to list yet', implode("\n", $messages['warning'] ?? []));
    }
}
