<?php
declare(strict_types=1);

namespace App\Markdown;

use App\Payment\Prices;
use App\Site\SiteState;

/**
 * Everything rendering needs besides the Markdown: the site state that links and media resolve
 * against, where links point (live site or a preview), and where problems are collected.
 */
final class RenderContext
{
    /**
     * @param string $linkBase Prefix for page links: '' on the live site, '/admin/preview/<id>' in a preview.
     */
    public function __construct(
        public readonly SiteState $state,
        public readonly ComponentRendererInterface $components,
        public readonly MediaUrls $mediaUrls = new MediaUrls(),
        public readonly string $linkBase = '',
        public readonly Diagnostics $diagnostics = new Diagnostics(),
        private ?Prices $prices = null,
    ) {
    }

    /**
     * Resolves a payment button's price key to what the theme shows (amount, currency, how
     * often), or records an error. Prices come from Admin → Payments, loaded on first use.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePrice(string $key): ?array
    {
        $this->prices ??= Prices::current();
        if (!$this->prices->enabled) {
            $this->diagnostics->warning('Payment button: payments are turned off in Settings, so the button isn\'t shown.');

            // The theme shows no button, only a notice when someone just tried to use it.
            return ['key' => $key, 'available' => false];
        }
        $problem = $this->prices->problem($key);
        if ($problem !== null) {
            $this->diagnostics->error(sprintf('Payment button: %s.', $problem));

            return null;
        }

        return $this->prices->byKey[$key]->toArray();
    }

    /**
     * Resolves a `page:<id>[#anchor]` reference or an external URL. Records an error and
     * returns null when it can't be used.
     */
    public function resolveLink(string $href): ?string
    {
        if (preg_match('/^page:(\d+)(#[A-Za-z0-9_-]+)?$/', $href, $m)) {
            $path = $this->state->path((int)$m[1]);
            if ($path === null) {
                $this->diagnostics->error(sprintf('Link to page %s, which won\'t exist on the site.', $m[1]));

                return null;
            }

            return $this->linkBase . $path . ($m[2] ?? '');
        }
        if (preg_match('#^(https?://[^\s]+|mailto:[^\s@]+@[^\s]+)$#i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '#')) {
            return $href;
        }
        if (str_starts_with($href, '/')) {
            $this->diagnostics->warning(sprintf('Link "%s" is a path: use page:<id> so it survives moves.', $href));

            return $href;
        }
        $this->diagnostics->error(sprintf('Link "%s" is not a page:<id>, http(s) or mailto link.', $href));

        return null;
    }

    /**
     * Resolves `media:<name>` to image data, or records an error. Alt text written in the
     * Markdown wins over the asset's own; one of them is required for an image.
     *
     * @return array<string, mixed>|null
     */
    public function resolveMedia(string $ref, bool $imageOnly = true, ?string $alt = null): ?array
    {
        if (!preg_match('/^media:([a-z0-9]+(?:-[a-z0-9]+)*)$/', $ref, $m)) {
            $this->diagnostics->error(sprintf('"%s": images must come from the media library (media:<name>).', $ref));

            return null;
        }
        $media = $this->state->media($m[1]);
        if ($media === null) {
            $this->diagnostics->error(sprintf('Media "%s" doesn\'t exist.', $m[1]));

            return null;
        }
        if ($imageOnly && !$media->isImage()) {
            $this->diagnostics->error(sprintf('Media "%s" is not an image.', $m[1]));

            return null;
        }
        $data = $this->mediaUrls->data($media);
        if ($alt !== null && trim($alt) !== '') {
            $data['alt'] = trim($alt);
        }
        if ($media->isImage() && trim((string)$data['alt']) === '') {
            $this->diagnostics->error(sprintf('Image "%s" has no alt text.', $m[1]));
        }

        return $data;
    }
}
