<?php
declare(strict_types=1);

namespace App\Controller;

use App\Service\SettingsService;
use App\Site\Feed;
use App\Site\SiteRenderer;
use App\Site\SiteStateFactory;
use Cake\Core\Configure;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventInterface;
use Cake\Http\Response;

/**
 * The public site: any path not taken by another route. Renders the published page at that
 * path, or follows a redirect, or shows the theme's 404 page.
 *
 * On the public port nginx serves most pages from the page cache; this is the fallback and the
 * development server's renderer. Its output is identical.
 */
class SiteController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function show(): Response
    {
        $path = $this->request->getUri()->getPath();
        $state = (new SiteStateFactory())->live();
        $renderer = new SiteRenderer();

        // A page's feed of posts; nginx serves the copy in the page cache in the container.
        if (str_ends_with($path, '/feed.xml')) {
            $page = $state->findByPath(substr($path, 0, -strlen('feed.xml')));
            $feed = $page === null ? null : Feed::atom(
                $state,
                $page,
                (string)(new SettingsService())->site($state->language($page))['site_name'],
                rtrim((string)Configure::read('Imprimatur.siteUrl'), '/'),
            );
            if ($feed !== null) {
                return $this->response
                    ->withType('application/atom+xml')
                    ->withHeader('Cache-Control', 'public, max-age=60')
                    ->withStringBody($feed);
            }
        }

        $node = $state->findByPath($path);
        if ($node !== null) {
            // Canonical form: directories end with a slash.
            $canonical = (string)$state->path($node->id);
            if ($canonical !== $path) {
                return $this->redirect($canonical, 301) ?? $this->response;
            }

            return $this->response
                ->withType('html')
                ->withHeader('Cache-Control', 'public, max-age=60')
                ->withStringBody($renderer->page($state, $node)->html);
        }

        $redirect = FactoryLocator::get('Table')->get('Redirects')->find()
            ->where(['from_path IN' => array_unique([$path, rtrim($path, '/') . '/', rtrim($path, '/')])])
            ->first();
        if ($redirect !== null) {
            $target = $redirect->get('node_id') !== null
                ? $state->path((int)$redirect->get('node_id'))
                : $redirect->get('to_url');
            if ($target !== null && $target !== '') {
                return $this->redirect((string)$target, 301) ?? $this->response;
            }
        }

        return $this->response
            ->withStatus(404)
            ->withType('html')
            ->withStringBody($renderer->notFound($state, language: $state->languages->ofPath($path)));
    }
}
