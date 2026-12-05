<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\SetupService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;

/**
 * `bin/cake setup_link`: while no account exists, prints a one-time link to create the first
 * admin. The container runs it at every start.
 */
class SetupLinkCommand extends Command
{
    public static function defaultName(): string
    {
        return 'setup_link';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Print a one-time link to create the first admin account (only while there are none).';
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $link = (new SetupService())->link();
        if ($link === null) {
            $io->verbose('Accounts exist; no setup link.');

            return static::CODE_SUCCESS;
        }
        $io->out('No admin account yet. Create one within the hour, from the LAN or the VPN:');
        $io->out('  ' . $link);

        return static::CODE_SUCCESS;
    }
}
