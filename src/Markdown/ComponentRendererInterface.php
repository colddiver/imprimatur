<?php
declare(strict_types=1);

namespace App\Markdown;

/**
 * Turns a component into HTML. Implemented by the active theme (ThemeComponentRenderer); the
 * Markdown layer only hands it data.
 */
interface ComponentRendererInterface
{
    /**
     * @param string $name Component name.
     * @param array<string, mixed> $data label, attributes (media resolved to image data, links to URLs),
     *   html (rendered content), images (image data of the images directly inside), children
     *   (for tabs, accordion, cards: list of [name, label, attributes, html]).
     */
    public function component(string $name, array $data): string;

    /**
     * An image from the media library, placed in the text.
     *
     * @param array<string, mixed> $image Image data (MediaUrls::data()).
     */
    public function image(array $image): string;
}
