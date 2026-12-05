<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\SiteIconService;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * The site icon on both doors: /favicon.ico, /icon-192.png, /icon-512.png and
 * /apple-touch-icon.png. Imprimatur's own icon until an Admin sets one in Settings.
 */
class SiteIconController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function show(string $file): Response
    {
        $path = (new SiteIconService())->path($file);
        if ($path === null || !is_file($path)) {
            throw new NotFoundException();
        }

        // Pages link with ?v=<version>; the bare URL (browsers ask for /favicon.ico on their
        // own) is cached for a day only, so a new icon shows up without a hard refresh.
        $cache = $this->request->getQuery('v') !== null ? 'public, max-age=31536000, immutable' : 'public, max-age=86400';

        return $this->response
            ->withFile($path)
            ->withType(str_ends_with($file, '.ico') ? 'image/x-icon' : 'image/png')
            ->withHeader('Cache-Control', $cache);
    }
}
