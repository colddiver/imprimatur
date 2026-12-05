<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * Renders content for the admin's review screen, without the public theme: each component is
 * a labelled box around its content, images are plain <img>. Enough to read what a page says
 * and where things are; the preview shows how it looks.
 */
final class ReviewComponentRenderer implements ComponentRendererInterface
{
    /**
     * @inheritDoc
     */
    public function component(string $name, array $data): string
    {
        $label = isset($data['label']) && $data['label'] !== '' ? ' ' . h((string)$data['label']) : '';
        $attributes = [];
        foreach ((array)($data['attributes'] ?? []) as $key => $value) {
            $attributes[] = h((string)$key) . '=' . h(is_array($value) ? (string)($value['name'] ?? $value['url'] ?? '…') : (string)$value);
        }
        $children = '';
        foreach ((array)($data['children'] ?? []) as $child) {
            $children .= sprintf(
                '<section class="review-component"><div class="review-component-name">%s%s</div>%s</section>',
                h((string)($child['name'] ?? '')),
                ($child['label'] ?? '') !== '' ? ' ' . h((string)$child['label']) : '',
                (string)($child['html'] ?? ''),
            );
        }
        $images = '';
        if (($data['html'] ?? '') === '') {
            foreach ((array)($data['images'] ?? []) as $image) {
                $images .= $this->image((array)$image);
            }
        }

        return sprintf(
            '<section class="review-component"><div class="review-component-name">%s%s%s</div>%s%s%s</section>',
            h($name),
            $label,
            $attributes ? ' <small>' . implode(' ', $attributes) . '</small>' : '',
            (string)($data['html'] ?? ''),
            $images,
            $children,
        );
    }

    /**
     * @inheritDoc
     */
    public function image(array $image): string
    {
        return sprintf(
            '<img class="review-image" src="%s" alt="%s" loading="lazy">',
            h((string)($image['url'] ?? '')),
            h((string)($image['alt'] ?? '')),
        );
    }
}
