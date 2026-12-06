<?php
declare(strict_types=1);

namespace App\Controller;

use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * Public media files, /m/<sha256>/<file>, from DATA/media/public. nginx serves these directly
 * in the container; this covers the development server.
 */
class MediaController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function show(string $sha256, string $file): Response
    {
        if (!preg_match('/^[0-9a-f]{64}$/', $sha256) || !preg_match('/^[a-z0-9-]+\.[a-z0-9]{2,4}$/', $file)) {
            throw new NotFoundException();
        }
        $path = DATA . 'media' . DS . 'public' . DS . $sha256 . DS . $file;
        if (!is_file($path)) {
            throw new NotFoundException();
        }

        $response = $this->response
            ->withFile($path)
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable');

        // Like nginx: an SVG opened on its own can't run anything.
        return str_ends_with($file, '.svg')
            ? $response->withHeader('Content-Security-Policy', "default-src 'none'; img-src data:; style-src 'unsafe-inline'; sandbox")
            : $response;
    }

    /**
     * A map image, /_map/<sha256>.webp, from DATA/cache/maps (App\Map\StaticMap).
     */
    public function map(string $file): Response
    {
        $path = DATA . 'cache' . DS . 'maps' . DS . $file;
        if (!preg_match('/^[0-9a-f]{64}\.webp$/', $file) || !is_file($path)) {
            throw new NotFoundException();
        }

        return $this->response
            ->withFile($path)
            ->withType('image/webp')
            ->withHeader('Cache-Control', 'public, max-age=31536000, immutable');
    }
}
