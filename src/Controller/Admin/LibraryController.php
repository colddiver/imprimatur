<?php
declare(strict_types=1);

namespace App\Controller\Admin;

use App\Service\ChangesetException;
use App\Service\MediaService;
use App\Service\MediaUsage;
use App\Service\SettingsService;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Psr\Http\Message\UploadedFileInterface;

/**
 * The media library: upload files, replace them with new versions, set alt text, caption and
 * focal point. Every change is a new version inside the current changeset. Shows where each
 * asset is used; Admins can delete the files of old versions, and media nothing uses.
 */
class LibraryController extends AdminController
{
    public function index(): void
    {
        $changeset = $this->currentChangeset();
        $drafts = [];
        if ($changeset) {
            $items = $this->fetchTable('ChangesetItems')->find()
                ->where(['changeset_id' => $changeset->get('id'), 'kind' => 'media'])
                ->all();
            foreach ($items as $item) {
                $drafts[(int)$item->get('target_id')] = $item->get('payload')['version_id'];
            }
        }
        $assets = $this->fetchTable('MediaAssets')->find()
            ->contain(['PublishedVersions'])
            ->where(['MediaAssets.deleted IS' => null])
            ->orderBy(['MediaAssets.name' => 'ASC'])
            ->all()->toList();
        $mediaUsage = new MediaUsage();
        $usage = $mediaUsage->live();
        $unusedOnly = (bool)$this->request->getQuery('unused');
        $needed = [];
        if ($unusedOnly) {
            $assets = array_values(array_filter($assets, fn($a): bool => !isset($usage[(string)$a->get('name')])));
            $needed = $mediaUsage->openChangesetNeeds();
        }
        $canDelete = $unusedOnly && $this->role() === 'admin';
        $this->set(compact('assets', 'drafts', 'usage', 'unusedOnly', 'needed', 'canDelete'));
    }

    public function upload(): ?Response
    {
        $this->request->allowMethod('post');
        $file = $this->request->getData('file');
        if (!$file instanceof UploadedFileInterface || $file->getError() !== UPLOAD_ERR_OK) {
            $this->Flash->error('Choose a file to upload (25 MB at most).');

            return $this->redirect($this->referer('/admin/library', true));
        }
        $name = trim((string)$this->request->getData('name'));
        if ($name === '') {
            $name = $this->nameFrom((string)$file->getClientFilename());
        }
        $tmp = tempnam(TMP, 'upload');
        $file->moveTo((string)$tmp);
        try {
            $changeset = $this->workingChangeset('Media');
            (new MediaService())->upload((int)$changeset->get('id'), $name, (string)$tmp, $file->getClientFilename(), [
                'alt' => $this->request->getData('alt'),
                'caption' => $this->request->getData('caption'),
                'translations' => $this->request->getData('translations', []),
            ], $this->author());
            $this->Flash->success(sprintf('Uploaded as media:%s in the changeset.', $name));
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/library');
        } finally {
            if (is_file((string)$tmp)) {
                unlink((string)$tmp);
            }
        }

        return $this->redirect('/admin/library/' . $name);
    }

    public function edit(string $name): ?Response
    {
        $asset = $this->fetchTable('MediaAssets')->find()->where(['name' => $name, 'deleted IS' => null])->first()
            ?? throw new NotFoundException();
        $changeset = $this->currentChangeset();
        $versionId = $asset->get('published_version_id');
        if ($changeset) {
            $item = $this->fetchTable('ChangesetItems')->find()
                ->where(['changeset_id' => $changeset->get('id'), 'kind' => 'media', 'target_id' => $asset->get('id')])->first();
            $versionId = $item?->get('payload')['version_id'] ?? $versionId;
        }

        if ($this->request->is('post')) {
            try {
                $changeset = $this->workingChangeset('Media');
                (new MediaService())->updateMeta((int)$changeset->get('id'), $name, [
                    'alt' => $this->request->getData('alt'),
                    'caption' => $this->request->getData('caption'),
                    'focal_x' => (float)$this->request->getData('focal_x', 0.5),
                    'focal_y' => (float)$this->request->getData('focal_y', 0.5),
                    'translations' => $this->request->getData('translations', []),
                ], $this->author());
                $this->Flash->success('Details saved in the changeset.');
            } catch (ChangesetException $e) {
                return $this->failed($e, '/admin/library/' . $name);
            }

            return $this->redirect('/admin/library/' . $name);
        }

        $version = $versionId === null ? null : $this->fetchTable('MediaVersions')->get((int)$versionId);
        $this->set(compact('asset', 'version'));
        $this->set('languages', (new SettingsService())->languages());
        $this->set('versions', $this->fetchTable('MediaVersions')->find()
            ->where(['media_asset_id' => $asset->get('id')])->orderBy(['id' => 'DESC'])->limit(50)->all());
        $usage = new MediaUsage();
        $this->set('livePages', $usage->live()[$name] ?? []);
        $this->set('draftChangesets', $usage->inOpenChangesets($name, (int)$asset->get('id')));
        $this->set('inUse', (new MediaService())->versionsInOpenChangesets());
        $this->set('isAdmin', $this->role() === 'admin');
        $this->set('changesetVersion', ($usage->openChangesetNeeds()[$name] ?? []) !== []);

        return null;
    }

    /**
     * Deletes an old version's file (Admin only, config/permissions.php).
     */
    public function purge(string $name, string $versionId): ?Response
    {
        $this->request->allowMethod('post');
        $version = $this->fetchTable('MediaVersions')->find()->where(['id' => (int)$versionId])->first();
        $asset = $this->fetchTable('MediaAssets')->find()->where(['name' => $name])->first();
        if ($version === null || $asset === null || (int)$version->get('media_asset_id') !== (int)$asset->get('id')) {
            throw new NotFoundException();
        }
        try {
            (new MediaService())->purgeVersion((int)$versionId, $this->author());
            $this->audit('media.purge', null, ['name' => $name, 'version_id' => (int)$versionId]);
            $this->Flash->success('The old version\'s file was deleted. It stays in the history.');
        } catch (ChangesetException $e) {
            return $this->failed($e, '/admin/library/' . $name);
        }

        return $this->redirect('/admin/library/' . $name);
    }

    /**
     * Deletes media that nothing uses (Admin only, config/permissions.php): `names[]`, from the
     * "Not on any live page" list or one asset's page. Media on a live page or needed by an open
     * changeset is kept, and the message says why.
     */
    public function delete(): ?Response
    {
        $this->request->allowMethod('post');
        $names = array_values(array_unique(array_filter(array_map('strval', (array)$this->request->getData('names')))));
        if ($names === []) {
            $this->Flash->warning('Select the media to delete.');

            return $this->redirect('/admin/library?unused=1');
        }
        $media = new MediaService();
        $usage = new MediaUsage();
        $deleted = [];
        $kept = [];
        foreach ($names as $name) {
            try {
                $media->deleteAsset($name, $usage);
                $deleted[] = $name;
            } catch (ChangesetException $e) {
                $kept[] = $e->getMessage();
            }
        }
        if ($deleted !== []) {
            $this->audit('media.delete', null, ['names' => $deleted]);
            $this->Flash->success(count($deleted) === 1
                ? sprintf('Deleted media:%s.', $deleted[0])
                : sprintf('Deleted %d media.', count($deleted)));
        }
        if ($kept !== []) {
            $this->Flash->warning('Not deleted: ' . implode(' ', $kept));
        }

        return $this->redirect('/admin/library?unused=1');
    }

    private function nameFrom(string $filename): string
    {
        $base = strtolower((string)preg_replace('/\.[^.]+$/', '', $filename));
        $name = trim((string)preg_replace('/[^a-z0-9]+/', '-', $base), '-');

        return $name !== '' ? substr($name, 0, 100) : 'file-' . date('YmdHis');
    }
}
