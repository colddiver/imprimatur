<?php
declare(strict_types=1);

namespace App\Site;

/**
 * Turns stored menu entries into what a theme displays: label, url, whether it's the current
 * page or contains it, and children. Entries pointing at pages that aren't visible are dropped.
 *
 * Another language than the main one has menus of its own (`main-fr`). Until one is made, it uses
 * the main language's, with each page's translation where there is one.
 */
final class MenuResolver
{
    public function __construct(
        private readonly SiteState $state,
        private readonly string $linkBase,
        private readonly string $currentPath,
        private readonly ?string $language = null,
    ) {
    }

    public function homeUrl(): string
    {
        $home = $this->state->home($this->language());

        return $this->linkBase . ($home === null ? '/' : $this->state->path($home->id));
    }

    /**
     * @return list<array{label: string, url: string, active: bool, current: bool, children: list<array<string, mixed>>}>
     */
    public function resolve(string $menu): array
    {
        $own = $this->state->menu($this->state->languages->menu($menu, $this->language()));
        if ($own !== []) {
            return $this->entries($own, 0, false);
        }

        return $this->entries($this->state->menu($menu), 0, true);
    }

    private function language(): string
    {
        return $this->language ?? $this->state->languages->main();
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @param bool $translate Whether entries lead to the translations of their pages, with their titles.
     * @return list<array{label: string, url: string, active: bool, current: bool, children: list<array<string, mixed>>}>
     */
    private function entries(array $entries, int $depth, bool $translate): array
    {
        $out = [];
        $home = $this->state->languages->prefix($this->language()) . '/';
        foreach ($entries as $entry) {
            $label = trim((string)($entry['label'] ?? ''));
            $url = null;
            $path = null;
            if (isset($entry['node_id'])) {
                $id = (int)$entry['node_id'];
                $translated = $translate ? $this->state->inLanguage($id, $this->language()) : $id;
                if ($translated !== $id) {
                    $id = $translated;
                    $label = '';
                }
                $path = $this->state->path($id);
                if ($path === null) {
                    continue;
                }
                $url = $this->linkBase . $path;
                if ($label === '') {
                    $label = (string)$this->state->node($id)?->title;
                }
            } elseif (isset($entry['url']) && preg_match('#^https?://#i', (string)$entry['url'])) {
                $url = (string)$entry['url'];
            }
            if ($url === null || $label === '') {
                continue;
            }
            $children = $depth < 2 ? $this->entries(array_values((array)($entry['children'] ?? [])), $depth + 1, $translate) : [];
            $current = $path !== null && $path === $this->currentPath;
            $active = $current
                || ($path !== null && $path !== $home && str_starts_with($this->currentPath, $path))
                || array_filter($children, fn(array $c): bool => $c['active']) !== [];
            $out[] = ['label' => $label, 'url' => $url, 'active' => $active, 'current' => $current, 'children' => $children];
        }

        return $out;
    }
}
