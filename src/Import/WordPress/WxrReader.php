<?php
declare(strict_types=1);

namespace App\Import\WordPress;

use RuntimeException;
use SimpleXMLElement;

/**
 * Reads a WordPress export file (WXR, Tools → Export) into the importer's neutral shape:
 *
 *     ['site' => 'https://…', 'pages' => [...], 'menus' => [...]]
 *
 * Only published pages and posts are taken. External entities and network access are off while
 * parsing (LIBXML_NONET, no entity substitution), so the file can't make the server fetch
 * anything.
 */
final class WxrReader
{
    private const NS = [
        'wp' => 'http://wordpress.org/export/1.2/',
        'content' => 'http://purl.org/rss/1.0/modules/content/',
        'excerpt' => 'http://wordpress.org/export/1.2/excerpt/',
    ];

    /**
     * @return array{site: string, pages: list<array<string, mixed>>, menus: list<array<string, mixed>>}
     */
    public static function read(string $xml): array
    {
        if (str_contains($xml, '<!ENTITY')) {
            throw new RuntimeException('The export file declares XML entities; refusing to read it.');
        }
        $root = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        if ($root === false || !isset($root->channel)) {
            throw new RuntimeException('This is not a WordPress export file.');
        }
        $channel = $root->channel;
        $wpChannel = $channel->children(self::NS['wp']);
        $site = rtrim((string)($wpChannel->base_blog_url ?: $channel->link), '/');

        $pages = [];
        $menuItems = [];
        foreach ($channel->item as $item) {
            $wp = $item->children(self::NS['wp']);
            $type = (string)$wp->post_type;
            $status = (string)$wp->status;
            if (in_array($type, ['page', 'post'], true) && $status === 'publish') {
                $pages[] = [
                    'id' => (int)$wp->post_id,
                    'type' => $type,
                    'parent' => (int)$wp->post_parent,
                    'order' => (int)$wp->menu_order,
                    'title' => html_entity_decode((string)$item->title, ENT_QUOTES | ENT_HTML5),
                    'slug' => (string)$wp->post_name,
                    'link' => (string)$item->link,
                    'date' => (string)$wp->post_date,
                    'excerpt' => trim((string)$item->children(self::NS['excerpt'])->encoded),
                    'html' => (string)$item->children(self::NS['content'])->encoded,
                ];
            } elseif ($type === 'nav_menu_item' && $status === 'publish') {
                $meta = [];
                foreach ($wp->postmeta as $postmeta) {
                    $meta[(string)$postmeta->meta_key] = (string)$postmeta->meta_value;
                }
                $menu = 'menu';
                foreach ($item->category as $category) {
                    if ((string)$category['domain'] === 'nav_menu') {
                        $menu = (string)$category['nicename'];
                    }
                }
                $menuItems[$menu][] = [
                    'id' => (int)$wp->post_id,
                    'title' => html_entity_decode((string)$item->title, ENT_QUOTES | ENT_HTML5),
                    'order' => (int)$wp->menu_order,
                    'parent_item' => (int)($meta['_menu_item_menu_item_parent'] ?? 0),
                    'page_id' => ($meta['_menu_item_type'] ?? '') === 'post_type' ? (int)($meta['_menu_item_object_id'] ?? 0) : null,
                    'url' => ($meta['_menu_item_type'] ?? '') === 'custom' ? (string)($meta['_menu_item_url'] ?? '') : null,
                ];
            }
        }

        $menus = [];
        foreach ($menuItems as $name => $items) {
            $menus[] = ['name' => $name, 'items' => $items];
        }

        return ['site' => $site, 'pages' => $pages, 'menus' => $menus];
    }
}
