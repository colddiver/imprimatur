<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Controller\AppController;
use App\Service\MediaService;
use Cake\Datasource\FactoryLocator;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;

/**
 * Any stored media version, published or draft, for previews and the media library:
 * /admin/media/<version id>. Admin door only.
 */
class MediaController extends AppController
{
    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);
        $this->autoRender = false;
    }

    public function file(string $versionId): Response
    {
        $version = FactoryLocator::get('Table')->get('MediaVersions')->find()->where(['id' => (int)$versionId])->first();
        if ($version === null) {
            throw new NotFoundException();
        }
        $path = (new MediaService())->storedPath((string)$version->get('sha256'), (string)$version->get('extension'));
        if (!is_file($path)) {
            throw new NotFoundException();
        }

        return $this->response
            ->withFile($path)
            ->withType((string)$version->get('mime_type'))
            ->withHeader('Cache-Control', 'private, max-age=3600')
            ->withHeader('Content-Security-Policy', 'sandbox');
    }
}
