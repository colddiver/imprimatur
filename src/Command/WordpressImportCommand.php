<?php
declare(strict_types=1);

namespace App\Command;

use App\Import\WordPress\Importer;
use App\Import\WordPress\ImportFile;
use App\Service\Author;
use App\Service\ChangesetException;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use RuntimeException;

/**
 * `bin/cake wordpress_import <file> [--media-base URL]`: import a WordPress export (WXR, from
 * Tools → Export) or the same data as JSON into one changeset, for review in the admin.
 */
class WordpressImportCommand extends Command
{
    public static function defaultName(): string
    {
        return 'wordpress_import';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Import a WordPress export (WXR or JSON) into a changeset.';
    }

    /**
     * @inheritDoc
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser
            ->addArgument('file', ['help' => 'WXR (.xml) or JSON export.', 'required' => true])
            ->addOption('media-base', [
                'help' => 'Download images from this base URL instead of the site (e.g. http://192.168.50.36:30040).',
            ]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $file = (string)$args->getArgument('file');
        if (!is_file($file)) {
            $io->error('No such file: ' . $file);

            return static::CODE_ERROR;
        }
        try {
            $data = ImportFile::read((string)file_get_contents($file));
            $mediaBase = (string)$args->getOption('media-base');
            $result = (new Importer())->import($data, Author::system(), $mediaBase !== '' ? $mediaBase : null);
        } catch (ChangesetException | RuntimeException $e) {
            $io->error($e->getMessage());

            return static::CODE_ERROR;
        }
        $io->out(sprintf('Changeset %d: %d page(s), %d image(s).', $result['changeset_id'], $result['pages'], $result['media']));
        foreach ($result['notes'] as $note) {
            $io->warning($note);
        }
        $io->out('Review and publish it in the admin: /admin/changesets/' . $result['changeset_id']);

        return static::CODE_SUCCESS;
    }
}
