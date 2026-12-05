<?php
declare(strict_types=1);

namespace App\Import\WordPress;

use App\Service\Author;
use App\Service\ChangesetException;
use App\Service\ChangesetService;
use App\Service\MediaService;
use App\Site\SiteStateFactory;
use Cake\Http\Client;
use Closure;
use Throwable;

/**
 * Imports a WordPress site into one changeset: pages with their tree, images into the media
 * library, the menu, and redirects where an address changes. Nothing goes live; a person
 * reviews the changeset (alt text, [TO CONFIRM] markers) and publishes it.
 *
 * Input is the neutral shape WxrReader produces (or the same as JSON).
 */
class Importer
{
    public const MAX_DOWNLOAD = 25 * 1024 * 1024;

    /**
     * @var array<string, string|null> Image (its original's path, lowercase) => media name, or null
     *   if it failed.
     */
    private array $imported = [];

    /**
     * @var array<string, true>
     */
    private array $mediaNames = [];

    /**
     * @var array<string, string> SHA-256 of a downloaded file => its media name.
     */
    private array $byContent = [];

    /**
     * @param \Closure(string): ?string|null $download URL => local temp file, or null on failure.
     *   Defaults to an HTTP download limited to the old site's host.
     */
    public function __construct(
        private readonly ChangesetService $changesets = new ChangesetService(),
        private readonly MediaService $media = new MediaService(),
        private readonly ?Closure $download = null,
    ) {
    }

    /**
     * @param array{site: string, pages: list<array<string, mixed>>, menus?: list<array<string, mixed>>} $data
     * @param string|null $mediaBase Download images from this base URL instead of the site's own
     *   (for example the WordPress container's LAN address when the public name isn't reachable).
     * @return array{changeset_id: int, pages: int, media: int, notes: list<string>}
     */
    public function import(array $data, Author $author, ?string $mediaBase = null): array
    {
        $this->imported = [];
        $this->mediaNames = [];
        $this->byContent = [];
        $site = rtrim($data['site'], '/');
        $siteHost = strtolower((string)parse_url($site, PHP_URL_HOST));
        $pages = array_values(array_filter($data['pages'], fn(array $p): bool => ($p['type'] ?? 'page') === 'page'));
        if ($pages === []) {
            throw new ChangesetException('The export contains no published pages.');
        }
        $notes = [];
        $posts = count($data['pages']) - count($pages);
        if ($posts > 0) {
            $notes[] = sprintf('%d post(s) were not imported (only pages are, for now).', $posts);
        }

        $changesetId = (int)$this->changesets->create(
            'Import from WordPress (' . ($siteHost ?: 'site') . ')',
            sprintf(
                '%d page(s) imported from %s. Check the alt text of every image and resolve each [TO CONFIRM] before publishing.',
                count($pages),
                $site,
            ),
            $author,
        )->get('id');

        // Pass 1: every page, parents first, so the tree and the page ids exist before any
        // link between pages is converted.
        $byId = [];
        foreach ($pages as $page) {
            $byId[(int)$page['id']] = $page;
        }
        $nodeIds = [];
        $pathToNode = [];
        $remaining = $byId;
        while ($remaining !== []) {
            $progress = false;
            foreach ($remaining as $wpId => $page) {
                $parent = (int)($page['parent'] ?? 0);
                if ($parent === (int)$wpId) {
                    $parent = 0;
                }
                if ($parent !== 0 && isset($byId[$parent]) && !isset($nodeIds[$parent])) {
                    continue;
                }
                $progress = true;
                $isFront = rtrim((string)$page['link'], '/') === $site;
                $result = $this->changesets->savePage($changesetId, null, [
                    'title' => trim((string)$page['title']) !== '' ? trim((string)$page['title']) : 'Untitled',
                    'slug' => $isFront ? 'home' : $this->slug((string)$page['slug'], (int)$wpId),
                    'parent_id' => $isFront || $parent === 0 || !isset($nodeIds[$parent]) ? null : $nodeIds[$parent],
                    'position' => ((int)($page['order'] ?? 0) + 1) * 10,
                    'body' => '',
                ], $author);
                $nodeIds[$wpId] = $result['node_id'];
                $pathToNode[$this->path((string)$page['link'])] = $result['node_id'];
                unset($remaining[$wpId]);
            }
            if (!$progress) {
                // A loop in the parents: put the rest at the top level.
                foreach (array_keys($remaining) as $wpId) {
                    $byId[$wpId]['parent'] = 0;
                    $remaining[$wpId]['parent'] = 0;
                }
                $notes[] = 'Some pages had a loop in their parents and were placed at the top level.';
            }
        }

        $resolvePage = function (string $url) use ($siteHost, $pathToNode, $nodeIds): ?int {
            $host = strtolower((string)parse_url($url, PHP_URL_HOST));
            if ($host !== '' && $host !== $siteHost && $host !== 'www.' . $siteHost && $siteHost !== 'www.' . $host) {
                return null;
            }
            parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
            if (isset($query['page_id']) && isset($nodeIds[(int)$query['page_id']])) {
                return $nodeIds[(int)$query['page_id']];
            }

            return $pathToNode[$this->path($url)] ?? null;
        };
        $importImage = fn(string $src, string $alt, ?string $caption): ?string => $this->importImage(
            $changesetId,
            $src,
            $alt,
            $caption,
            $author,
            $siteHost,
            $mediaBase,
        );
        $converter = new HtmlConverter($resolvePage, $importImage);

        // Pass 2: the content.
        foreach ($byId as $wpId => $page) {
            $converted = $converter->convert((string)$page['html']);
            foreach ($converted['notes'] as $note) {
                $notes[] = sprintf('"%s": %s', $page['title'], $note);
            }
            $this->changesets->savePage($changesetId, $nodeIds[$wpId], [
                'body' => $converted['markdown'],
                'excerpt' => $this->plain((string)($page['excerpt'] ?? '')) ?: null,
                'meta_description' => $this->description((string)($page['excerpt'] ?? ''), $converted['markdown']),
            ], $author);
        }

        // The menu: WordPress's main menu if there is one, else the top-level pages.
        $this->changesets->setMenu($changesetId, 'main', $this->menu($data['menus'] ?? [], $nodeIds, $byId, $site, $resolvePage), $author);

        // Redirects where an address changes.
        $state = (new SiteStateFactory())->forChangeset($changesetId);
        foreach ($byId as $wpId => $page) {
            $old = $this->path((string)$page['link']);
            $new = $state->path($nodeIds[$wpId]);
            if ($new !== null && $old !== $new && $old !== '/') {
                $this->changesets->addRedirect($changesetId, $old, $nodeIds[$wpId], null);
            }
        }

        $failed = $this->failedImages();
        $media = $this->importedImages();
        if ($failed > 0) {
            $notes[] = sprintf('%d image(s) could not be downloaded; they are marked [TO CONFIRM] in the pages.', $failed);
        }

        return [
            'changeset_id' => $changesetId,
            'pages' => count($nodeIds),
            'media' => $media,
            'notes' => array_values(array_unique($notes)),
        ];
    }

    private function importImage(
        int $changesetId,
        string $src,
        string $alt,
        ?string $caption,
        Author $author,
        string $siteHost,
        ?string $mediaBase,
    ): ?string {
        $host = strtolower((string)parse_url($src, PHP_URL_HOST));
        if (!preg_match('#^https?://#i', $src) || ($host !== $siteHost && $host !== 'www.' . $siteHost && $siteHost !== 'www.' . $host)) {
            // Only the old site's own files are downloaded.
            return null;
        }
        // WordPress serves one image at several addresses: each size (photo-300x200.jpg), with
        // or without www, http or https. They are one image: imported once, at full size.
        $path = (string)parse_url($src, PHP_URL_PATH);
        $original = (string)preg_replace('/-\d+x\d+(\.[A-Za-z0-9]+)$/', '$1', $path);
        $key = strtolower($original);
        if (array_key_exists($key, $this->imported)) {
            return $this->imported[$key];
        }
        $base = $mediaBase !== null && $mediaBase !== ''
            ? rtrim($mediaBase, '/')
            : (string)preg_replace('#^(https?://[^/]+).*$#i', '$1', $src);
        $file = null;
        foreach (array_unique([$base . $original, $base . $path]) as $url) {
            $file = $this->download !== null ? ($this->download)($url) : $this->httpDownload($url);
            if ($file !== null) {
                break;
            }
        }
        if ($file === null) {
            return $this->imported[$key] = null;
        }
        // The same file under another name (uploaded twice to WordPress): one image too.
        $hash = (string)hash_file('sha256', $file);
        if (isset($this->byContent[$hash])) {
            unlink($file);

            return $this->imported[$key] = $this->byContent[$hash];
        }
        $name = $this->mediaName($src);
        try {
            $this->media->upload($changesetId, $name, $file, basename((string)parse_url($src, PHP_URL_PATH)), [
                'alt' => $alt !== '' ? $alt : null,
                'caption' => $caption,
            ], $author);
        } catch (ChangesetException) {
            return $this->imported[$key] = null;
        } finally {
            if (is_file($file)) {
                unlink($file);
            }
        }
        $this->byContent[$hash] = $name;

        return $this->imported[$key] = $name;
    }

    /**
     * How many images were imported: several addresses can share one (sizes, same content).
     */
    private function importedImages(): int
    {
        return count(array_unique(array_filter($this->imported, fn(?string $name): bool => $name !== null)));
    }

    /**
     * How many images couldn't be downloaded.
     */
    private function failedImages(): int
    {
        return count(array_keys($this->imported, null, true));
    }

    private function httpDownload(string $url): ?string
    {
        try {
            $response = (new Client(['timeout' => 30, 'redirect' => 0]))->get($url);
        } catch (Throwable) {
            return null;
        }
        if (!$response->isOk() || strlen($response->getStringBody()) > self::MAX_DOWNLOAD) {
            return null;
        }
        $file = (string)tempnam(TMP, 'wpimg');
        file_put_contents($file, $response->getStringBody());

        return $file;
    }

    /**
     * A media name from the file name, without WordPress's size and "-scaled" suffixes, unique
     * within the import.
     */
    private function mediaName(string $src): string
    {
        $base = strtolower(pathinfo((string)parse_url($src, PHP_URL_PATH), PATHINFO_FILENAME));
        $base = (string)preg_replace(['/-\d+x\d+$/', '/-scaled$/', '/-e\d{10,}$/'], '', $base);
        $base = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');
        $base = substr($base !== '' ? $base : 'image', 0, 100);
        $name = $base;
        for ($i = 2; isset($this->mediaNames[$name]); $i++) {
            $name = $base . '-' . $i;
        }
        $this->mediaNames[$name] = true;

        return $name;
    }

    /**
     * @param list<array<string, mixed>> $menus
     * @param array<int, int> $nodeIds
     * @param array<int, array<string, mixed>> $pages
     * @param \Closure(string): ?int $resolvePage
     * @return list<array<string, mixed>>
     */
    private function menu(array $menus, array $nodeIds, array $pages, string $site, Closure $resolvePage): array
    {
        $chosen = null;
        foreach ($menus as $menu) {
            if (in_array($menu['name'], ['main', 'primary', 'main-menu', 'primary-menu', 'header'], true)) {
                $chosen = $menu;
                break;
            }
        }
        $chosen ??= $menus[0] ?? null;

        if ($chosen === null) {
            $top = array_filter($pages, fn(array $p): bool => (int)($p['parent'] ?? 0) === 0 && rtrim((string)$p['link'], '/') !== $site);
            $key = fn(array $p): array => [(int)($p['order'] ?? 0), (string)$p['title']];
            usort($top, fn(array $a, array $b): int => $key($a) <=> $key($b));

            return array_values(array_map(
                fn(array $p): array => ['label' => (string)$p['title'], 'node_id' => $nodeIds[(int)$p['id']]],
                $top,
            ));
        }

        $items = $chosen['items'];
        usort($items, fn(array $a, array $b): int => (int)$a['order'] <=> (int)$b['order']);
        $build = function (int $parent, int $depth) use (&$build, $items, $nodeIds, $resolvePage): array {
            $out = [];
            foreach ($items as $item) {
                if ((int)$item['parent_item'] !== $parent) {
                    continue;
                }
                $entry = ['label' => (string)$item['title']];
                if (!empty($item['page_id']) && isset($nodeIds[(int)$item['page_id']])) {
                    $entry['node_id'] = $nodeIds[(int)$item['page_id']];
                } elseif (!empty($item['url'])) {
                    $node = $resolvePage((string)$item['url']);
                    if ($node !== null) {
                        $entry['node_id'] = $node;
                    } elseif (preg_match('#^https?://#i', (string)$item['url']) && $entry['label'] !== '') {
                        $entry['url'] = (string)$item['url'];
                    } else {
                        continue;
                    }
                } else {
                    continue;
                }
                if ($depth < 2) {
                    $children = $build((int)$item['id'], $depth + 1);
                    if ($children) {
                        $entry['children'] = $children;
                    }
                }
                $out[] = $entry;
            }

            return $out;
        };

        return $build(0, 0);
    }

    private function slug(string $slug, int $wpId): string
    {
        $slug = trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower(rawurldecode($slug))), '-');

        return $slug !== '' ? substr($slug, 0, 120) : 'page-' . $wpId;
    }

    /**
     * The path of a URL, normalized to /a/b/.
     */
    private function path(string $url): string
    {
        $path = trim((string)parse_url($url, PHP_URL_PATH), '/');

        return $path === '' ? '/' : '/' . $path . '/';
    }

    private function plain(string $html): string
    {
        return trim((string)preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5)));
    }

    /**
     * The excerpt, or the first paragraph of the text, cut at a word under 155 characters.
     */
    private function description(string $excerpt, string $markdown): ?string
    {
        $text = $this->plain($excerpt);
        if ($text === '') {
            foreach (preg_split("/\n{2,}/", $markdown) ?: [] as $block) {
                $block = trim($block);
                if ($block !== '' && !preg_match('/^(#|!\[|:::|::|\||-|\*|>|\[TO CONFIRM)/', $block)) {
                    $text = $this->plain((string)preg_replace('/[*_`]|\[([^\]]*)\]\([^)]*\)/', '$1', $block));
                    break;
                }
            }
        }
        if ($text === '') {
            return null;
        }
        if (mb_strlen($text) <= 155) {
            return $text;
        }
        $cut = mb_substr($text, 0, 155);

        return rtrim(mb_substr($cut, 0, (int)mb_strrpos($cut, ' ')), ' ,.;:') . '…';
    }
}
