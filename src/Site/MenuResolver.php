<?php
declare(strict_types=1);

namespace App\Site;

/**
 * Turns stored menu entries into what a theme displays: label, url, whether it's the current
 * page or contains it, and children. Entries pointing at pages that aren't visible are dropped.
 */
final class MenuResolver
{
    public function __construct(
        private readonly SiteState $state,
        private readonly string $linkBase,
        private readonly string $currentPath,
    ) {
    }

    public function homeUrl(): string
    {
        return $this->linkBase . '/';
    }

    /**
     * @return list<array{label: string, url: string, active: bool, current: bool, children: list<array<string, mixed>>}>
     */
    public function resolve(string $menu): array
    {
        return $this->entries($this->state->menu($menu), 0);
    }

    /**
     * @param list<array<string, mixed>> $entries
     * @return list<array{label: string, url: string, active: bool, current: bool, children: list<array<string, mixed>>}>
     */
    private function entries(array $entries, int $depth): array
    {
        $out = [];
        foreach ($entries as $entry) {
            $label = trim((string)($entry['label'] ?? ''));
            $url = null;
            $path = null;
            if (isset($entry['node_id'])) {
                $path = $this->state->path((int)$entry['node_id']);
                if ($path === null) {
                    continue;
                }
                $url = $this->linkBase . $path;
                if ($label === '') {
                    $label = (string)$this->state->node((int)$entry['node_id'])?->title;
                }
            } elseif (isset($entry['url']) && preg_match('#^https?://#i', (string)$entry['url'])) {
                $url = (string)$entry['url'];
            }
            if ($url === null || $label === '') {
                continue;
            }
            $children = $depth < 2 ? $this->entries(array_values((array)($entry['children'] ?? [])), $depth + 1) : [];
            $current = $path !== null && $path === $this->currentPath;
            $active = $current
                || ($path !== null && $path !== '/' && str_starts_with($this->currentPath, $path))
                || array_filter($children, fn(array $c): bool => $c['active']) !== [];
            $out[] = ['label' => $label, 'url' => $url, 'active' => $active, 'current' => $current, 'children' => $children];
        }

        return $out;
    }
}
