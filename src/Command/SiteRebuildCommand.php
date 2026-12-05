<?php
declare(strict_types=1);

namespace App\Command;

use App\Service\MediaService;
use App\Service\PageCacheService;
use App\Site\SiteStateFactory;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;

/**
 * `bin/cake site_rebuild`: rewrite the public media files and the page cache from the
 * published state. The container runs it on every start, so a new image (with theme changes)
 * never serves pages rendered by the old one.
 */
class SiteRebuildCommand extends Command
{
    public static function defaultName(): string
    {
        return 'site_rebuild';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Rebuild the public media files and the page cache from the published site.';
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $state = (new SiteStateFactory())->published();
        (new MediaService())->publishFiles($state);
        $pages = (new PageCacheService())->rebuild($state);
        $io->out(sprintf('Page cache rebuilt: %d page(s).', $pages));

        return static::CODE_SUCCESS;
    }
}
