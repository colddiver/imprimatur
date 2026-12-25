<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * The components content may use, and what each accepts. Every theme provides a template per
 * component (templates/element/components/<name>.php), checked by the theme contract test.
 *
 * Attribute types:
 *   enum   one of the listed values
 *   media  `media:<asset-name>` of an existing media asset: an image, or any file with `file`
 *   link   `page:<id>` (optionally #anchor), or an http(s):// or mailto: URL
 *   text   free text, up to 200 characters
 *   flag   on when present: `{disabled}` (or `disabled=true`; `disabled=false` is off)
 *   price  the key of a price allowed in Admin → Payments (Stripe)
 *   video  the address of a YouTube or Vimeo video (VideoUrl)
 *   number a number from `min` to `max`, whole with `integer`
 *   page   a page on the site, page:<id> (passed to the theme as its id)
 *
 * `requiredUnless` names a flag that, when on, makes a required attribute optional.
 */
final class ComponentRegistry
{
    /**
     * @var array<string, array{leaf: bool, label: string, attributes: array<string, array{type: string, values?: list<string>, required?: bool, requiredUnless?: string, file?: bool, min?: int|float, max?: int|float, integer?: bool}>, children?: string, parent?: string, images?: bool, once?: bool, map?: bool, posts?: bool}>
     */
    public const COMPONENTS = [
        'hero' => [
            'leaf' => false,
            'label' => 'none',
            'attributes' => [
                'image' => ['type' => 'media'],
                // The app's icon: small, rounded, inside the hero above the title.
                'icon' => ['type' => 'media'],
                'variant' => ['type' => 'enum', 'values' => ['default', 'dark', 'light']],
                // split: text beside the image; cover: the image fills the hero behind the text.
                'layout' => ['type' => 'enum', 'values' => ['split', 'cover']],
            ],
        ],
        'gallery' => [
            'leaf' => false,
            'label' => 'none',
            'images' => true,
            'attributes' => [
                'columns' => ['type' => 'enum', 'values' => ['2', '3', '4']],
                // small: thumbnails (square, six across on wide screens); large, the default: the
                // whole images, `columns` across.
                'size' => ['type' => 'enum', 'values' => ['small', 'large']],
            ],
        ],
        'cards' => [
            'leaf' => false,
            'label' => 'none',
            'children' => 'card',
            'attributes' => [
                'columns' => ['type' => 'enum', 'values' => ['2', '3', '4']],
            ],
        ],
        'card' => [
            'leaf' => false,
            'label' => 'optional',
            'parent' => 'cards',
            'attributes' => [
                'image' => ['type' => 'media'],
                'href' => ['type' => 'link'],
                // cover: a photo across the top of the card; icon: a small square image (app icons).
                'image-style' => ['type' => 'enum', 'values' => ['cover', 'icon']],
            ],
        ],
        // Text beside an image, the image on the left or the right (`side`); on phones the image
        // comes first. Several in a row, alternating sides, make a page of features or steps.
        'split' => [
            'leaf' => false,
            'label' => 'none',
            'attributes' => [
                'image' => ['type' => 'media', 'required' => true],
                'side' => ['type' => 'enum', 'values' => ['left', 'right']],
            ],
        ],
        'callout' => [
            'leaf' => false,
            'label' => 'optional',
            'attributes' => [
                'variant' => ['type' => 'enum', 'values' => ['info', 'tip', 'warning', 'danger']],
            ],
        ],
        'button' => [
            'leaf' => true,
            'label' => 'required',
            'attributes' => [
                'href' => ['type' => 'link', 'required' => true, 'requiredUnless' => 'disabled'],
                'variant' => ['type' => 'enum', 'values' => ['primary', 'secondary', 'outline']],
                // Shown greyed out with "Coming soon", not a link (an app not yet released).
                // href is then optional; when given, it is used once disabled is removed.
                'disabled' => ['type' => 'flag'],
                // The site's own image as the button (a store's official badge); the label is then
                // its accessible name. Not shown while disabled: a badge is for an app that is out.
                'image' => ['type' => 'media'],
            ],
        ],
        'tabs' => [
            'leaf' => false,
            'label' => 'none',
            'children' => 'tab',
            'attributes' => [],
        ],
        'tab' => [
            'leaf' => false,
            'label' => 'required',
            'parent' => 'tabs',
            'attributes' => [],
        ],
        'accordion' => [
            'leaf' => false,
            'label' => 'none',
            'children' => 'item',
            'attributes' => [],
        ],
        'item' => [
            'leaf' => false,
            'label' => 'required',
            'parent' => 'accordion',
            'attributes' => [],
        ],
        'video' => [
            'leaf' => true,
            'label' => 'optional',
            'attributes' => [
                'src' => ['type' => 'media', 'required' => true, 'file' => true],
                'poster' => ['type' => 'media'],
            ],
        ],
        // A YouTube or Vimeo video. Nothing loads from the video site until the visitor clicks:
        // the page shows the label (the video's title) over the poster, or a plain panel.
        'embed' => [
            'leaf' => true,
            'label' => 'optional',
            'attributes' => [
                'url' => ['type' => 'video', 'required' => true],
                'poster' => ['type' => 'media'],
            ],
        ],
        // The posts under a page, newest first: by default those of the page it is on (a blog or
        // news page), or those of `from` (latest news on the home page), at most `limit`, only
        // those tagged `tag`.
        'posts' => [
            'leaf' => true,
            'label' => 'none',
            'posts' => true,
            'attributes' => [
                'from' => ['type' => 'page'],
                'limit' => ['type' => 'number', 'min' => 1, 'max' => 100, 'integer' => true],
                'tag' => ['type' => 'text'],
            ],
        ],
        // A map with one or more pins: a live map (Leaflet) once in view, a still image made from map
        // tiles when the page is rendered until then (and without JavaScript), the places listed
        // under it. zoom: 3
        // (a continent) to 18 (a building); by default 14 for one pin, the closest that fits for several.
        'map' => [
            'leaf' => false,
            'label' => 'none',
            'map' => true,
            'children' => 'pin',
            'attributes' => [
                'zoom' => ['type' => 'number', 'min' => 3, 'max' => 18, 'integer' => true],
            ],
        ],
        // A place on a map; the label names it.
        'pin' => [
            'leaf' => true,
            'label' => 'required',
            'parent' => 'map',
            'attributes' => [
                'lat' => ['type' => 'number', 'required' => true, 'min' => -85, 'max' => 85],
                'lon' => ['type' => 'number', 'required' => true, 'min' => -180, 'max' => 180],
            ],
        ],
        // A file to download (a PDF, a sheet…) from the media library, as a card with its type and
        // size. Its label is the card's title (the file's name without one).
        'download' => [
            'leaf' => true,
            'label' => 'optional',
            'attributes' => [
                'file' => ['type' => 'media', 'required' => true, 'file' => true],
            ],
        ],
        // The contact form (name, email, subject, message, consent). Its label is the send
        // button's text. At most one per page. Messages go to Admin → Messages.
        'contact-form' => [
            'leaf' => true,
            'label' => 'optional',
            'once' => true,
            'attributes' => [
                // The privacy policy, linked from the consent line.
                'privacy' => ['type' => 'link', 'required' => true],
                // The subject selected at first.
                'subject' => ['type' => 'enum', 'values' => ['general', 'privacy']],
            ],
        ],
        // A payment button: pays through Stripe Checkout. Its label is the button's text. The
        // amount comes from the price an Admin allowed in Admin → Payments, never from the page.
        // `for` names what the payment is for (donation, tip, support…): the "thank you", the
        // Payments list and Telegram use it, and "donation" makes Stripe's button say Donate.
        'payment' => [
            'leaf' => true,
            'label' => 'optional',
            'attributes' => [
                'price' => ['type' => 'price', 'required' => true],
                'for' => ['type' => 'text'],
            ],
        ],
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::COMPONENTS);
    }

    /**
     * @return array{leaf: bool, label: string, attributes: array<string, array{type: string, values?: list<string>, required?: bool, requiredUnless?: string, file?: bool, min?: int|float, max?: int|float, integer?: bool}>, children?: string, parent?: string, images?: bool, once?: bool, map?: bool, posts?: bool}|null
     */
    public static function get(string $name): ?array
    {
        return self::COMPONENTS[$name] ?? null;
    }
}
