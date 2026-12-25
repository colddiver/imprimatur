<?php
declare(strict_types=1);

namespace App\Site;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The Atom feed of a page's posts (<page path>feed.xml), newest first: written into the page cache
 * at each publish, like the sitemap, and linked from the page and its posts.
 */
final class Feed
{
    public const ENTRIES = 20;

    /**
     * @param string $base The site's address (SITE_URL), without the final slash.
     */
    public static function atom(SiteState $state, SiteNode $page, string $siteName, string $base): ?string
    {
        $posts = array_slice($state->posts($page->id), 0, self::ENTRIES);
        if ($posts === [] || $base === '') {
            return null;
        }
        $url = $base . $state->path($page->id);
        $x = fn(string $text): string => htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $updated = self::date($posts[0]->postDate);

        $xml = '<?xml version="1.0" encoding="utf-8"?>' . "\n"
            . '<feed xmlns="http://www.w3.org/2005/Atom" xml:lang="' . $state->language($page) . '">' . "\n"
            . '  <title>' . $x(self::title($page, $siteName)) . "</title>\n"
            . '  <id>' . $x($url) . "</id>\n"
            . '  <link rel="alternate" type="text/html" href="' . $x($url) . '"/>' . "\n"
            . '  <link rel="self" type="application/atom+xml" href="' . $x($url . 'feed.xml') . '"/>' . "\n"
            . '  <updated>' . $updated . "</updated>\n";
        foreach ($posts as $post) {
            $postUrl = $base . $state->path($post->id);
            $summary = $post->excerpt ?? $post->metaDescription;
            $xml .= "  <entry>\n"
                . '    <title>' . $x($post->title) . "</title>\n"
                . '    <id>' . $x($postUrl) . "</id>\n"
                . '    <link rel="alternate" type="text/html" href="' . $x($postUrl) . '"/>' . "\n"
                . '    <published>' . self::date($post->postDate) . "</published>\n"
                . '    <updated>' . self::date($post->postDate) . "</updated>\n"
                . ($summary !== null ? '    <summary>' . $x($summary) . "</summary>\n" : '');
            foreach ($post->tags as $tag) {
                $xml .= '    <category term="' . $x($tag) . '"/>' . "\n";
            }
            $xml .= "  </entry>\n";
        }

        return $xml . "</feed>\n";
    }

    /**
     * The feed's title: the page's, with the site's name.
     */
    public static function title(SiteNode $page, string $siteName): string
    {
        return $siteName !== '' && $siteName !== $page->title ? $page->title . ' · ' . $siteName : $page->title;
    }

    /**
     * A post date ("Y-m-d H:i:s", UTC) in RFC 3339; the epoch for a post without one.
     */
    private static function date(?string $date): string
    {
        $parsed = $date === null ? false : DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $date, new DateTimeZone('UTC'));

        return ($parsed ?: new DateTimeImmutable('@0'))->format(DateTimeInterface::RFC3339);
    }
}
