<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\BackupService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Console\ConsoleOptionParser;
use Cake\Core\Configure;

/**
 * `bin/cake backup [--reason pre-migrate]`: copy the database to DATA/backups.
 *
 * The container's entrypoint runs it before the migrations on every start.
 */
class BackupCommand extends Command
{
    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Copy the database to DATA/backups, keeping the newest copies for each reason.';
    }

    /**
     * @inheritDoc
     */
    protected function buildOptionParser(ConsoleOptionParser $parser): ConsoleOptionParser
    {
        return $parser->addOption('reason', [
            'help' => 'Label in the file name (a-z, 0-9, dashes).',
            'default' => 'manual',
        ]);
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $reason = (string)$args->getOption('reason');
        $keep = $reason === 'nightly'
            ? (int)Configure::read('Imprimatur.nightlyBackupsToKeep', 14)
            : (int)Configure::read('Imprimatur.backupsToKeep', 10);
        $path = (new BackupService(keep: $keep))->backup($reason);

        $io->out($path === null ? 'Nothing to back up yet (no database).' : 'Backup written: ' . $path);

        return static::CODE_SUCCESS;
    }
}
