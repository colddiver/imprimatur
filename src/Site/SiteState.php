<?php
declare(strict_types=1);

namespace App\Site;

/**
 * One complete state of the site: which pages exist, where they sit in the tree, what they
 * say, which media versions and menus are in use.
 *
 * The published site is one state. A changeset's preview is the published state with the
 * changeset's items applied. Everything that renders the site, checks a changeset or computes
 * redirects works from a SiteState, so preview and live can never diverge.
 *
 * Paths: a root page with the slug `home` is the home page, `/`. Any other page lives at the
 * slugs of its ancestors and itself: `/apps/example-app/`. Pages in another language than the
 * site's main one live under its prefix, with a home page of their own: `/fr/`, `/fr/apps/`.
 *
 * Translations: a page and those made from it (translationOf) are one group, with at most one
 * page per language.
 *
 * Scheduled posts: a state "as of" a moment (asOf()) leaves out the posts dated after it, as if
 * they weren't published yet: no path, so no page, list entry, feed entry, link or sitemap line.
 * The live site is the published state as of now. A state without a moment (the published
 * state in the admin, a changeset's preview) shows every post.
 */
final class SiteState
{
    public const HOME_SLUG = 'home';

    /**
     * @var array<int, string|null> Memoized paths.
     */
    private array $paths = [];

    /**
     * @param array<int, \App\Site\SiteNode> $nodes All nodes, visible or not, by id.
     * @param array<string, \App\Site\SiteMedia> $media Media by asset name.
     * @param array<string, list<array<string, mixed>>> $menus Menu entries by menu name.
     * @param int|null $changesetId The changeset applied, or null for the published state.
     * @param string|null $asOf UTC "YYYY-MM-DD HH:MM:SS": posts dated later are left out. Null
     *   shows every post.
     * @param \App\Site\Languages $languages The site's languages.
     */
    public function __construct(
        private readonly array $nodes,
        private readonly array $media,
        private readonly array $menus,
        public readonly ?int $changesetId = null,
        public readonly ?string $asOf = null,
        public readonly Languages $languages = new Languages(),
    ) {
    }

    /**
     * This state as of a moment (UTC, "YYYY-MM-DD HH:MM:SS"): posts dated later are left out.
     */
    public function asOf(string $now): self
    {
        return new self($this->nodes, $this->media, $this->menus, $this->changesetId, $now, $this->languages);
    }

    /**
     * The earliest date of a post this state leaves out (it appears then), or null if none.
     * Without a moment (asOf null), nothing is left out.
     */
    public function nextScheduledPost(): ?string
    {
        if ($this->asOf === null) {
            return null;
        }
        $next = null;
        foreach ($this->nodes as $node) {
            if ($node->hasContent() && $node->isScheduledAfter($this->asOf) && ($next === null || $node->postDate < $next)) {
                $next = $node->postDate;
            }
        }

        return $next;
    }

    public function isPreview(): bool
    {
        return $this->changesetId !== null;
    }

    public function node(int $id): ?SiteNode
    {
        return $this->nodes[$id] ?? null;
    }

    /**
     * @return array<int, \App\Site\SiteNode>
     */
    public function allNodes(): array
    {
        return $this->nodes;
    }

    /**
     * A node is visible when it and all its ancestors have content and aren't deleted.
     */
    public function isVisible(int $id): bool
    {
        return $this->path($id) !== null;
    }

    /**
     * The URL path of a visible node, or null if it isn't visible.
     */
    public function path(int $id): ?string
    {
        if (array_key_exists($id, $this->paths)) {
            return $this->paths[$id];
        }
        $this->paths[$id] = null; // Guards against cycles while computing.

        $node = $this->nodes[$id] ?? null;
        if ($node === null || !$node->hasContent()) {
            return null;
        }
        if ($this->asOf !== null && $node->isScheduledAfter($this->asOf)) {
            return null;
        }
        // Written in a language the site no longer has.
        if (!$this->languages->has($this->language($node))) {
            return null;
        }
        if ($node->parentId === null) {
            $path = $this->languages->prefix($this->language($node)) . ($node->slug === self::HOME_SLUG ? '/' : '/' . $node->slug . '/');
        } else {
            $parentPath = $this->path($node->parentId);
            if ($parentPath === null) {
                return null;
            }
            $path = $parentPath . $node->slug . '/';
        }

        return $this->paths[$id] = $path;
    }

    /**
     * The language a page is written in.
     */
    public function language(SiteNode $node): string
    {
        return $node->language ?? $this->languages->main();
    }

    /**
     * The visible versions of a page by language, itself included, in the site's language order.
     *
     * @return array<string, \App\Site\SiteNode>
     */
    public function translations(SiteNode $node): array
    {
        if ($this->languages->others() === []) {
            return [$this->language($node) => $node];
        }
        $group = self::translationGroup($node);
        $found = [];
        foreach ($this->nodes as $other) {
            if (self::translationGroup($other) === $group && $this->isVisible($other->id)) {
                $found[$this->language($other)] ??= $other;
            }
        }
        $found[$this->language($node)] = $node;
        $ordered = [];
        foreach ($this->languages->all() as $code) {
            if (isset($found[$code])) {
                $ordered[$code] = $found[$code];
            }
        }

        return $ordered;
    }

    /**
     * The version of a page a reader of $language gets: its translation, or the page itself
     * when there is none.
     */
    public function inLanguage(int $id, string $language): int
    {
        $node = $this->nodes[$id] ?? null;
        if ($node === null || $this->language($node) === $language) {
            return $id;
        }

        return ($this->translations($node)[$language] ?? $node)->id;
    }

    /**
     * What a page and its translations have in common: the id of the page they were made from.
     */
    public static function translationGroup(SiteNode $node): int
    {
        return $node->translationOf ?? $node->id;
    }

    /**
     * A language's home page, or null while it has none.
     */
    public function home(string $language): ?SiteNode
    {
        return $this->findByPath($this->languages->prefix($language) . '/');
    }

    /**
     * The visible node at a path. Accepts paths with or without the trailing slash.
     */
    public function findByPath(string $path): ?SiteNode
    {
        $normalized = '/' . trim($path, '/');
        $normalized = $normalized === '/' ? '/' : $normalized . '/';
        foreach ($this->nodes as $node) {
            if ($this->path($node->id) === $normalized) {
                return $node;
            }
        }

        return null;
    }

    /**
     * Visible children of a node (or the root pages for null), in order.
     *
     * @return list<\App\Site\SiteNode>
     */
    public function children(?int $parentId): array
    {
        $children = array_filter(
            $this->nodes,
            fn(SiteNode $node): bool => $node->parentId === $parentId && $this->isVisible($node->id),
        );
        usort($children, fn(SiteNode $a, SiteNode $b): int => [$a->position, $a->id] <=> [$b->position, $b->id]);

        return $children;
    }

    /**
     * Visible ancestors from the root down, not including the node itself.
     *
     * @return list<\App\Site\SiteNode>
     */
    public function ancestors(int $id): array
    {
        $chain = [];
        $node = $this->nodes[$id] ?? null;
        $seen = [];
        while ($node !== null && $node->parentId !== null && !isset($seen[$node->parentId])) {
            $seen[$node->parentId] = true;
            $node = $this->nodes[$node->parentId] ?? null;
            if ($node !== null) {
                array_unshift($chain, $node);
            }
        }

        return $chain;
    }

    /**
     * The visible posts under a page, newest first (by post date, then the newest node).
     *
     * @return list<\App\Site\SiteNode>
     */
    public function posts(?int $parentId): array
    {
        $posts = array_values(array_filter($this->children($parentId), fn(SiteNode $n): bool => $n->type === 'post'));
        usort($posts, fn(SiteNode $a, SiteNode $b): int => [(string)$b->postDate, $b->id] <=> [(string)$a->postDate, $a->id]);

        return $posts;
    }

    /**
     * The visible pages under a page (or the root), in order: its children without the posts.
     *
     * @return list<\App\Site\SiteNode>
     */
    public function pages(?int $parentId): array
    {
        return array_values(array_filter($this->children($parentId), fn(SiteNode $n): bool => $n->type !== 'post'));
    }

    /**
     * All visible nodes, depth first in tree order.
     *
     * @return list<\App\Site\SiteNode>
     */
    public function visibleNodes(?int $parentId = null): array
    {
        $out = [];
        foreach ($this->children($parentId) as $child) {
            $out[] = $child;
            array_push($out, ...$this->visibleNodes($child->id));
        }

        return $out;
    }

    public function media(string $name): ?SiteMedia
    {
        return $this->media[$name] ?? null;
    }

    /**
     * @return array<string, \App\Site\SiteMedia>
     */
    public function allMedia(): array
    {
        return $this->media;
    }

    public function mediaById(int $assetId): ?SiteMedia
    {
        foreach ($this->media as $media) {
            if ($media->assetId === $assetId) {
                return $media;
            }
        }

        return null;
    }

    /**
     * Raw entries of a menu: `[{label, node_id?, url?, children?}]`.
     *
     * @return list<array<string, mixed>>
     */
    public function menu(string $name): array
    {
        return $this->menus[$name] ?? [];
    }

    /**
     * @return array<string, list<array<string, mixed>>>
     */
    public function allMenus(): array
    {
        return $this->menus;
    }
}
