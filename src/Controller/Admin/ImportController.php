<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Import\WordPress\Importer;
use App\Import\WordPress\ImportFile;
use App\Service\ChangesetException;
use Cake\Http\Response;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Importing a WordPress site into a changeset. Admins only.
 */
class ImportController extends AdminController
{
    protected ?string $defaultTable = '';

    public function index(): ?Response
    {
        if (!$this->request->is('post')) {
            return null;
        }
        $file = $this->request->getData('file');
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $this->Flash->error('Choose the export file (WordPress: Tools → Export → All content).');

            return $this->redirect('/admin/import');
        }
        set_time_limit(600);
        try {
            $data = ImportFile::read((string)$file->getStream());
            $result = (new Importer())->import($data, $this->author(), trim((string)$this->request->getData('media_base')) ?: null);
        } catch (ChangesetException | RuntimeException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect('/admin/import');
        }
        $this->audit('wordpress.import', $result['changeset_id'], ['pages' => $result['pages'], 'media' => $result['media']]);
        $this->selectChangeset($result['changeset_id']);
        $this->Flash->success(sprintf(
            'Imported %d page(s) and %d image(s) into a changeset. Review it before publishing.',
            $result['pages'],
            $result['media'],
        ));
        foreach (array_slice($result['notes'], 0, 15) as $note) {
            $this->Flash->warning($note);
        }

        return $this->redirect('/admin/changesets/' . $result['changeset_id']);
    }
}
