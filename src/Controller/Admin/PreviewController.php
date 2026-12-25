<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Model\Entity\Changeset;
use App\Site\SiteRenderer;
use App\Site\SiteStateFactory;
use App\Theme\ThemeRegistry;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * The whole site as it will be once a changeset is published: /admin/preview/<id>/<path>.
 * Links stay inside the preview; draft media come from /admin/media/<version>. Also the live
 * site in another theme, before an Admin switches to it.
 */
class PreviewController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function show(string $id): Response
    {
        $changeset = FactoryLocator::get('Table')->get('Changesets')->find()->where(['id' => (int)$id])->first();
        if (!$changeset instanceof Changeset) {
            throw new NotFoundException();
        }
        $base = '/admin/preview/' . (int)$id;
        $path = substr($this->request->getUri()->getPath(), strlen($base)) ?: '/';

        $state = (new SiteStateFactory())->forChangeset((int)$id);
        $renderer = new SiteRenderer();
        $banner = [
            'id' => (int)$id,
            'title' => (string)$changeset->get('title'),
            'back' => '/admin/changesets/' . (int)$id,
        ];

        $node = $state->findByPath($path);
        if ($node === null) {
            return $this->response->withStatus(404)->withType('html')
                ->withStringBody($renderer->notFound($state, $base, $banner, $state->languages->ofPath($path)));
        }
        // A preview shows scheduled posts; the banner says when the live site will.
        if ($node->isScheduledAfter(gmdate('Y-m-d H:i:s'))) {
            $banner['scheduled'] = $node->postDate;
        }

        return $this->response
            ->withType('html')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex')
            ->withStringBody($renderer->page($state, $node, $base, $banner)->html);
    }

    /**
     * The live site in another theme, before switching to it: /admin/theme-preview/<theme>/<path>.
     */
    public function theme(string $folder): Response
    {
        $theme = ThemeRegistry::all()[$folder] ?? throw new NotFoundException();
        $base = '/admin/theme-preview/' . $folder;
        $path = substr($this->request->getUri()->getPath(), strlen($base)) ?: '/';

        $state = (new SiteStateFactory())->live();
        $renderer = new SiteRenderer(theme: $theme);
        $banner = ['theme' => $theme->title, 'back' => '/admin/settings'];

        $node = $state->findByPath($path);
        $response = $this->response
            ->withType('html')
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('X-Robots-Tag', 'noindex');
        if ($node === null) {
            return $response->withStatus(404)
                ->withStringBody($renderer->notFound($state, $base, $banner, $state->languages->ofPath($path)));
        }

        return $response->withStringBody($renderer->page($state, $node, $base, $banner)->html);
    }
}
