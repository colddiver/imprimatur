<?php
declare(strict_types=1);

namespace App\Controller\Api;

use App\Markdown\ComponentRegistry;
use App\Payment\Prices;
use App\Site\SiteNode;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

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
        $theme = ThemeRegistry::active();
        $prices = Prices::current();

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
            ], $state->visibleNodes()),
            'menus' => $state->allMenus(),
            'media' => array_values(array_map(fn($media): array => [
                'name' => $media->name,
                'mime_type' => $media->mimeType,
                'width' => $media->width,
                'height' => $media->height,
                'alt' => $media->alt,
                'caption' => $media->caption,
            ], $state->allMedia())),
            'theme' => ['name' => $theme->folder, 'layouts' => $theme->layouts, 'menus' => $theme->menus],
            'components' => ComponentRegistry::COMPONENTS,
            // The prices payment buttons may use (Admin → Payments). Read-only for agents.
            'prices' => array_values(array_map(fn($price): array => $price->toArray(), $prices->byKey)),
            'payments_ready' => $prices->ready && $prices->enabled,
            'payments_enabled' => $prices->enabled,
            'rules' => [
                'Content is Markdown (CommonMark + GFM). Raw HTML is escaped.',
                'Link pages as [text](page:ID); never by path.',
                'Images come from the media library: ![alt](media:name). Every image needs alt text.',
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
                'Every app (product) page has the same structure, with the "landing" layout: (1) :::hero{icon="media:APP-icon"} '
                    . '(optionally image="media:APP-screenshot" beside the text) holding "# App name", a one-line tagline and '
                    . '::button[Download on the App Store]{disabled}; (2) "## Features" then ::::cards{columns=3} with one '
                    . ':::card[Feature] of one or two sentences each; (3) "## Screenshots" then :::gallery{columns=3} with '
                    . 'the screenshots, each with alt text; (4) "## Requirements" as a short list (device, OS version, '
                    . 'anything else needed); (5) "## Privacy": one or two sentences on what the app collects, and a link '
                    . 'to its privacy policy page. Nothing after that: the user manual and guides are child pages of the '
                    . 'app page, listed automatically as cards at the end (give each an excerpt). Leave out a section '
                    . 'only when there is nothing to put in it (no screenshots yet), never reorder them.',
                'A payment button: ::payment[Button text]{price="KEY" for="donation"}, KEY from "prices" (an Admin adds '
                    . 'them; you can\'t, and never write an amount or a payment link yourself). for says what the payment '
                    . 'is for, in a word or two (donation, tip, support): the thank-you says "Thank you for your tip!". '
                    . 'The theme shows the amount next to the button. With "payments_ready" false (payments turned off '
                    . 'in Settings, or Stripe not set up) '
                    . 'or no prices, don\'t add one: say so in the changeset.',
                'A top-level page with the slug "home" is the home page.',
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

        return $this->json(self::nodeData($node, $state->path($node->id)));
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
    public static function nodeData(SiteNode $node, ?string $path): array
    {
        return [
            'id' => $node->id,
            'parent_id' => $node->parentId,
            'position' => $node->position,
            'path' => $path,
            'title' => $node->title,
            'slug' => $node->slug,
            'body' => $node->body,
            'excerpt' => $node->excerpt,
            'meta_description' => $node->metaDescription,
            'layout' => $node->layout,
            'tags' => $node->tags,
            'revision_id' => $node->revisionId,
        ];
    }
}
