<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * The components content may use, and what each accepts. Every theme provides a template per
 * component (templates/element/components/<name>.php), checked by the theme contract test.
 *
 * Attribute types:
 *   enum   one of the listed values
 *   media  `media:<asset-name>` of an existing media asset
 *   link   `page:<id>` (optionally #anchor), or an http(s):// or mailto: URL
 *   text   free text, up to 200 characters
 *   flag   on when present: `{disabled}` (or `disabled=true`; `disabled=false` is off)
 *   price  the key of a price allowed in Admin → Payments (Stripe)
 *
 * `requiredUnless` names a flag that, when on, makes a required attribute optional.
 */
final class ComponentRegistry
{
    /**
     * @var array<string, array{leaf: bool, label: string, attributes: array<string, array{type: string, values?: list<string>, required?: bool, requiredUnless?: string}>, children?: string, parent?: string, images?: bool, once?: bool}>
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
                'src' => ['type' => 'media', 'required' => true],
                'poster' => ['type' => 'media'],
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
     * @return array{leaf: bool, label: string, attributes: array<string, array{type: string, values?: list<string>, required?: bool, requiredUnless?: string}>, children?: string, parent?: string, images?: bool, once?: bool}|null
     */
    public static function get(string $name): ?array
    {
        return self::COMPONENTS[$name] ?? null;
    }
}
