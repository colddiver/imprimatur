<?php
declare(strict_types=1);

namespace App\Service;

use App\Map\StaticMap;
use App\Site\Feed;
use App\Site\SiteRenderer;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use Cake\Core\Configure;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Throwable;

/**
 * Renders the whole published site to static files after each publish:
 * DATA/cache/site/<path>/index.html, 404.html, 50x.html and sitemap.xml. nginx serves them directly on
 * the public port and only falls back to PHP for what isn't there.
 *
 * The site is small, so every publish rebuilds everything into a fresh directory and then
 * switches the `site` symlink to it in one atomic rename: visitors never see a half-written
 * cache, and menus or titles changed on one page are right on all pages.
 *
 * The cache holds the site as of the moment it was built, so posts scheduled later are left out.
 * The date of the next one is kept in DATA/cache/next-post (outside the served directory, so
 * visitors can't read it); the scheduler calls rebuildIfDue() every minute and rebuilds once that
 * date has come.
 */
class PageCacheService
{
    public function __construct(
        private readonly string $root = DATA . 'cache',
        private readonly SiteRenderer $renderer = new SiteRenderer(),
    ) {
    }

    private ?SettingsService $settingsService = null;

    /**
     * @param \App\Site\SiteState $state The published state; it is taken as of $now.
     * @param string|null $now UTC "YYYY-MM-DD HH:MM:SS", the current time by default.
     * @return int Number of pages written.
     */
    public function rebuild(SiteState $state, ?string $now = null): int
    {
        $state = $state->asOf($now ?? gmdate('Y-m-d H:i:s'));
        if (!is_dir($this->root)) {
            mkdir($this->root, 0770, true);
        }
        $build = sprintf('%s/site-%s-%s', $this->root, gmdate('YmdHis'), bin2hex(random_bytes(3)));
        mkdir($build, 0770);

        $count = 0;
        try {
            foreach ($state->visibleNodes() as $node) {
                $path = (string)$state->path($node->id);
                $dir = $build . rtrim($path, '/');
                if (!is_dir($dir)) {
                    mkdir($dir, 0770, true);
                }
                file_put_contents($dir . '/index.html', $this->renderer->page($state, $node)->html);
                $count++;
                $siteUrl = rtrim((string)Configure::read('Imprimatur.siteUrl'), '/');
                $feed = Feed::atom($state, $node, (string)$this->settings()->site($state->language($node))['site_name'], $siteUrl);
                if ($feed !== null) {
                    file_put_contents($dir . '/feed.xml', $feed);
                }
            }
            file_put_contents($build . '/404.html', $this->renderer->notFound($state));
            file_put_contents($build . '/50x.html', $this->renderer->serverError($state));
            $sitemap = $this->sitemap($state);
            if ($sitemap !== null) {
                file_put_contents($build . '/sitemap.xml', $sitemap);
            }
        } catch (Throwable $e) {
            $this->remove($build);
            throw $e;
        }

        $link = $this->root . '/site';
        $tmpLink = $this->root . '/site.' . bin2hex(random_bytes(3)) . '.tmp';
        symlink(basename($build), $tmpLink);
        rename($tmpLink, $link);

        foreach (glob($this->root . '/site-*', GLOB_ONLYDIR) ?: [] as $old) {
            if ($old !== $build) {
                $this->remove($old);
            }
        }
        $this->writeNextPost($state->nextScheduledPost());
        // Every map on the live site was just used; the images no page has shown for a week go.
        (new StaticMap(dir: $this->root . '/maps'))->prune();

        return $count;
    }

    /**
     * Rebuilds the cache if a scheduled post's date has come since it was built.
     *
     * @param string|null $now UTC "YYYY-MM-DD HH:MM:SS", the current time by default.
     * @return bool Whether it rebuilt.
     */
    public function rebuildIfDue(SiteStateFactory $states = new SiteStateFactory(), ?string $now = null): bool
    {
        $now ??= gmdate('Y-m-d H:i:s');
        $next = $this->nextPost();
        if ($next === null || $next > $now) {
            return false;
        }
        $this->rebuild($states->published(), $now);

        return true;
    }

    /**
     * When the next scheduled post appears (UTC "YYYY-MM-DD HH:MM:SS"), or null if none is waiting.
     */
    public function nextPost(): ?string
    {
        $file = $this->root . '/next-post';
        $next = is_file($file) ? trim((string)file_get_contents($file)) : '';

        return $next === '' ? null : $next;
    }

    private function writeNextPost(?string $next): void
    {
        $file = $this->root . '/next-post';
        if ($next === null) {
            if (is_file($file)) {
                unlink($file);
            }

            return;
        }
        $tmp = $file . '.' . bin2hex(random_bytes(3)) . '.tmp';
        file_put_contents($tmp, $next . "\n");
        rename($tmp, $file);
    }

    /**
     * Removes the cache, so every request goes to PHP (used when the theme changes).
     */
    public function clear(): void
    {
        $link = $this->root . '/site';
        if (is_link($link)) {
            unlink($link);
        }
        foreach (glob($this->root . '/site-*', GLOB_ONLYDIR) ?: [] as $dir) {
            $this->remove($dir);
        }
        // Without a cache, PHP renders the live site as of each request: nothing to wait for.
        $this->writeNextPost(null);
    }

    private function settings(): SettingsService
    {
        return $this->settingsService ??= new SettingsService();
    }

    private function sitemap(SiteState $state): ?string
    {
        $base = rtrim((string)Configure::read('Imprimatur.siteUrl'), '/');
        if ($base === '') {
            return null;
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach ($state->visibleNodes() as $node) {
            $xml .= '  <url><loc>' . htmlspecialchars($base . $state->path($node->id), ENT_XML1) . '</loc></url>' . "\n";
        }

        return $xml . "</urlset>\n";
    }

    private function remove(string $dir): void
    {
        if (!is_dir($dir) || is_link($dir)) {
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
