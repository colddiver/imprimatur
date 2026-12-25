<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Markdown\ComponentRegistry;
use App\Payment\Prices;
use App\Service\TranslationStatus;
use App\Site\PagePatterns;
use App\Site\SiteNode;
use App\Site\SiteState;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use stdClass;

/**
 * Read-only views of the live site for agents.
 */
class SiteController extends ApiController
{
    /**
     * GET /api/site: the page tree, menus, media and what content may use.
     */
    public function index(): Response
    {
        $state = (new SiteStateFactory())->published();
        $now = gmdate('Y-m-d H:i:s');
        $theme = ThemeRegistry::active();
        $prices = Prices::current();
        $outdated = (new TranslationStatus())->outdated($state);

        return $this->json([
            'pages' => array_map(fn($node): array => [
                'id' => $node->id,
                'parent_id' => $node->parentId,
                'position' => $node->position,
                'title' => $node->title,
                'slug' => $node->slug,
                'path' => $state->path($node->id),
                'layout' => $node->layout,
                'type' => $node->type,
                'language' => $state->language($node),
                'translation_of' => $node->translationOf,
                // A translation whose original has changed since: GET the page for what changed.
                'outdated' => isset($outdated[$node->id]),
                'post_date' => $node->postDate,
                // Published, but visitors see it only from post_date.
                'scheduled' => $node->isScheduledAfter($now),
            ], $state->visibleNodes()),
            // The main language first: its pages have no prefix in their address.
            'languages' => $state->languages->all(),
            'menus' => $state->allMenus(),
            'media' => array_values(array_map(fn($media): array => [
                'name' => $media->name,
                'mime_type' => $media->mimeType,
                'width' => $media->width,
                'height' => $media->height,
                'alt' => $media->alt,
                'caption' => $media->caption,
                // The alt text and caption in the site's other languages, by code.
                'translations' => $media->translations === [] ? new stdClass() : $media->translations,
            ], $state->allMedia())),
            'theme' => [
                'name' => $theme->folder,
                'layouts' => $theme->layouts,
                // What each layout is for, so an agent can pick the right one for a page.
                'layout_descriptions' => $theme->layoutDescriptions(),
                'menus' => $theme->menus,
            ],
            'components' => ComponentRegistry::COMPONENTS,
            // Kinds of page with a fixed structure: start such a page from its Markdown.
            'patterns' => PagePatterns::forApi(),
            // The prices payment buttons may use (Admin → Payments). Read-only for agents.
            'prices' => array_values(array_map(fn($price): array => $price->toArray(), $prices->byKey)),
            'payments_ready' => $prices->ready && $prices->enabled,
            'payments_enabled' => $prices->enabled,
            'rules' => [
                'Content is Markdown (CommonMark + GFM). Raw HTML is escaped.',
                'Link pages as [text](page:ID); never by path. A section of a page: page:ID#heading-in-lower-case-with-dashes.',
                'A guide or manual in chapters: the guide\'s first page and its chapters (subpages) all with the manual '
                    . 'layout, each chapter divided by ## headings, which become its table of contents.',
                'Images come from the media library: ![alt](media:name). Every image needs alt text.',
                'News, articles and stories are posts: create them with type "post" under the page that lists them '
                    . '(a blog or news page), with the article layout, a post_date (UTC, "YYYY-MM-DD HH:MM:SS"; now when '
                    . 'omitted), tags and an excerpt. The page lists them with ::posts (newest first; {limit=N tag="..."}); '
                    . 'another page shows the latest with ::posts{from="page:ID" limit=3}. Each such page gets an Atom feed. '
                    . 'A post_date in the future schedules the post: once published, visitors see it (and its place in '
                    . 'lists, the feed and links to it) only from that date. Don\'t link to a scheduled post from a page '
                    . 'that is already live: the link leads nowhere until the date.',
                'Components use directive syntax: :::name[label]{attr="value"} ... ::: (leaf: ::name[label]{...}).',
                'An outer component nesting others uses more colons: ::::cards around :::card.',
                'No classes, ids or styles in content. Mark anything unverified as [TO CONFIRM: what].',
                'A contact form: ::contact-form[Button text]{privacy="page:ID" subject=general|privacy}. privacy (the privacy '
                    . 'policy page) is required; at most one per page. Messages go to Admin > Messages; never write the '
                    . 'recipient\'s email address on the page.',
                'An app icon goes in the hero: :::hero{icon="media:NAME"} shows it small, with rounded corners, above '
                    . 'the title. Never put an app icon in the text as a plain image.',
                'A button for something not available yet: ::button[Download on the App Store]{disabled} (greyed out, '
                    . '"Coming soon", not a link; href optional). When it is out, remove disabled and set href.',
                'A store button (App Store, Google Play...) shows the store\'s official badge from the media library: '
                    . '::button[Download APP on the App Store]{href="https://apps.apple.com/..." image="media:NAME"}. The '
                    . 'text becomes its accessible name. Upload only the store\'s own artwork, unmodified, and follow its '
                    . 'rules (Apple: https://developer.apple.com/app-store/marketing/guidelines/, one badge per page). '
                    . 'With no badge in the library, leave image out: a text button.',
                'Every app (product) page has the same structure, with the "landing" layout: (1) :::hero{icon="media:APP-icon"} '
                    . '(optionally image="media:APP-screenshot" beside the text) holding "# App name", a one-line tagline and '
                    . '::button[Download on the App Store]{disabled} (self-hosted software: a button to its source or '
                    . 'service instead); optionally a short intro after the hero (up to 3 paragraphs or callouts, such as '
                    . 'a research-project warning) or a "## What it is" section; (2) "## Features" then ::::cards{columns=3} '
                    . 'with one :::card[Feature] of one or two sentences each; (3) "## Screenshots" then :::gallery{columns=3} '
                    . 'with the screenshots, each with alt text; (4) "## Requirements" as a short list (device, OS version, '
                    . 'anything else needed); (5) "## Privacy": one or two sentences on what the app collects, and a link '
                    . 'to its privacy policy page. Requirements and Privacy are required for an App Store app (its hero '
                    . 'button mentions the App Store), optional for other software. Other sections (a quick start, open '
                    . 'source, references) may come anywhere after Features. The user manual and guides are child pages '
                    . 'of the app page, listed automatically as cards at the end (give each an excerpt). Leave out an '
                    . 'optional section only when there is nothing to put in it, never reorder the standard ones. Start '
                    . 'from patterns.product.markdown and replace every placeholder; the checks warn when the page '
                    . 'drifts from the pattern.',
                'A payment button: ::payment[Button text]{price="KEY" for="donation"}, KEY from "prices" (an Admin adds '
                    . 'them; you can\'t, and never write an amount or a payment link yourself). for says what the payment '
                    . 'is for, in a word or two (donation, tip, support): the thank-you says "Thank you for your tip!". '
                    . 'The theme shows the amount next to the button. With "payments_ready" false (payments turned off '
                    . 'in Settings, or Stripe not set up) '
                    . 'or no prices, don\'t add one: say so in the changeset.',
                'Photos: :::gallery holding only images (each with alt text, optionally a "caption" as the image title). '
                    . 'For many photos use :::gallery{size=small} (thumbnails). Gallery images and big images in the text '
                    . 'open full size when clicked: never link an image to its own file.',
                'Text beside an image: :::split{image="media:NAME" side=left|right} holding the text (a ## heading and '
                    . 'a paragraph or a short list). Several in a row, alternating sides, for features or steps.',
                'Your own video: ::video[Caption]{src="media:NAME" poster="media:NAME"}, src an MP4 from the media library '
                    . '(H.264 and AAC, its index at the front so it starts at once; 25 MB at most). Always give the poster '
                    . '(a still from the video, the same shape, with alt text: the video itself loads only when played) and '
                    . 'the caption, which also names the player for screen readers.',
                'A YouTube or Vimeo video: ::embed[Title of the video]{url="https://www.youtube.com/watch?v=…"}, '
                    . 'optionally poster="media:NAME" (a still from the video). Only YouTube and Vimeo addresses; '
                    . 'never embed code.',
                'A map: :::map holding one ::pin[Name of the place]{lat=45.5017 lon=-73.5673} per place, then :::. '
                    . 'Give each place\'s own coordinates. The map fits the pins; zoom=3 (a continent) to 18 (a building) '
                    . 'on :::map sets it (one pin: 14 by default, a neighbourhood).',
                'A file to download (a PDF, a manual): upload it to the media library, then '
                    . '::download[Title of the document]{file="media:NAME"}; the theme shows its type and size. Always '
                    . 'give the title.',
                'A top-level page with the slug "home" is the home page.',
                'Translations, when "languages" has more than one: create the page with translation_of=ID and language=CODE '
                    . '(a page of its own, with its own title, slug and body; its layout and place come from the original). '
                    . 'Translate a parent before its subpages, and the home page first. Keep links as they are: page:ID leads to '
                    . 'the reader\'s language when that page has a translation. The menus of another language are named '
                    . '"main-CODE" and "footer-CODE" (lower case); without one, the main menu is used with the translated pages.',
                'A page with "outdated": true is a translation whose original has changed since. GET it: original_changes has the '
                    . 'original\'s texts then (old) and now (new). Bring the changes over and save it with matches_original: true; '
                    . 'without that it stays outdated. When you edit a page that has translations, update them in the same changeset.',
                'An image\'s alt text and caption in other languages: PATCH its media with translations: {"fr": {"alt": "...", '
                    . '"caption": "..."}}. Alt text written on a page is in that page\'s language and wins.',
            ],
        ]);
    }

    /**
     * GET /api/nodes/{id}: one live page with its Markdown.
     */
    public function node(string $id): Response
    {
        $state = (new SiteStateFactory())->published();
        $node = $state->node((int)$id);
        if ($node === null || !$node->hasContent()) {
            throw new NotFoundException('No such page on the live site.');
        }

        return $this->json(self::nodeData($node, $state));
    }

    /**
     * Any other /api URL. There is deliberately no publish endpoint.
     */
    public function notFound(): Response
    {
        return $this->json(['error' => 'No such API endpoint. See GET /api/site for what agents can do.'], 404);
    }

    /**
     * @return array<string, mixed>
     */
    public static function nodeData(SiteNode $node, SiteState $state): array
    {
        $changes = (new TranslationStatus())->outdated($state, $node->id)[$node->id] ?? [];

        return [
            'id' => $node->id,
            'type' => $node->type,
            'parent_id' => $node->parentId,
            'position' => $node->position,
            'path' => $state->path($node->id),
            'language' => $state->language($node),
            'translation_of' => $node->translationOf,
            // For a translation that is behind: its original's texts when it was made, and now.
            'original_changes' => $changes === [] ? null : $changes,
            'title' => $node->title,
            'slug' => $node->slug,
            'body' => $node->body,
            'excerpt' => $node->excerpt,
            'meta_description' => $node->metaDescription,
            'layout' => $node->layout,
            'tags' => $node->tags,
            'post_date' => $node->postDate,
            'revision_id' => $node->revisionId,
        ];
    }
}
