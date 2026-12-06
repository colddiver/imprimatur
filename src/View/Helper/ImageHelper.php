<?php
declare(strict_types=1);

namespace App\View\Helper;

use Cake\View\Helper;

/**
 * Responsive images from the media library, for themes: a <picture> with the WebP variants, then
 * the same widths in the original format, with width and height (no layout shift), lazy loading
 * and the focal point. Themes decide the sizes and classes; the markup is the same for all.
 *
 * $image is what the renderer passes to a theme's image element: url, srcset (WebP),
 * fallbackSrcset, width, height, alt, focalX, focalY.
 *
 * @property \Cake\View\Helper\HtmlHelper $Html
 * @extends \Cake\View\Helper<\Cake\View\View>
 */
class ImageHelper extends Helper
{
    /**
     * @var array<int|string, array<string, mixed>|string>
     */
    protected array $helpers = ['Html'];

    /**
     * @param array<string, mixed> $image
     * @param array{class?: string, sizes?: string, eager?: bool} $options sizes: the `sizes`
     *   attribute (how wide the image is drawn); eager: load at once (top of the page).
     */
    public function picture(array $image, array $options = []): string
    {
        $sizes = $options['sizes'] ?? '100vw';
        $responsive = ($image['fallbackSrcset'] ?? '') !== '';
        $img = $this->Html->tag('img', null, [
            'src' => $image['url'],
            'alt' => (string)($image['alt'] ?? ''),
            'class' => $options['class'] ?? null,
            'loading' => !empty($options['eager']) ? 'eager' : 'lazy',
            'decoding' => 'async',
            'width' => $image['width'] ? (int)$image['width'] : null,
            'height' => $image['height'] ? (int)$image['height'] : null,
            'srcset' => $responsive ? $image['fallbackSrcset'] : null,
            'sizes' => $responsive ? $sizes : null,
            'style' => sprintf(
                'object-position: %d%% %d%%',
                round((float)($image['focalX'] ?? 0.5) * 100),
                round((float)($image['focalY'] ?? 0.5) * 100),
            ),
        ]);
        if (!$responsive || ($image['srcset'] ?? '') === '') {
            return $img;
        }
        $source = $this->Html->tag('source', null, ['type' => 'image/webp', 'srcset' => $image['srcset'], 'sizes' => $sizes]);

        return '<picture>' . $source . $img . '</picture>';
    }

    /**
     * A `sizes` attribute from the widths the theme draws an image at, by media condition, never
     * more than the file's own width: the browser draws the image at the size given here, so a
     * bigger slot would stretch it.
     *
     * @param array<string, mixed> $image
     * @param array<string, int> $slots Pixel widths by media condition, widest first, e.g.
     *   ['(min-width: 1200px)' => 1140, '(min-width: 992px)' => 960].
     * @param string $otherwise The width below the last condition.
     */
    public function sizes(array $image, array $slots, string $otherwise = '100vw'): string
    {
        $parts = [];
        foreach ($slots as $condition => $px) {
            $px = $image['width'] ? min($px, (int)$image['width']) : $px;
            $parts[] = $condition . ' ' . $px . 'px';
        }
        $parts[] = $otherwise;

        return implode(', ', $parts);
    }
}
