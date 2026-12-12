<?php
declare(strict_types=1);

namespace App\Command;

use App\Contact\ContactService;
use App\Service\BackupService;
use App\Service\PageCacheService;
use Cake\Command\Command;
use Cake\Console\Arguments;
use Cake\Console\ConsoleIo;
use Cake\Core\Configure;
use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;
use Throwable;

/**
 * `bin/cake scheduler`: the container's clock, run by supervisord next to nginx and PHP-FPM
 * (there is no cron in the image). Takes the nightly database copy at NIGHTLY_BACKUP_AT, then
 * deletes contact form messages past their retention period. Every minute, it rebuilds the page
 * cache once a scheduled post's date has come, so the post appears on the live site.
 *
 * The data volume is also covered by TrueNAS snapshots; this copy is consistent even if a
 * snapshot lands in the middle of a write.
 */
class SchedulerCommand extends Command
{
    private bool $running = true;

    /**
     * @inheritDoc
     */
    public static function defaultName(): string
    {
        return 'scheduler';
    }

    /**
     * @inheritDoc
     */
    public static function getDescription(): string
    {
        return 'Run scheduled jobs (scheduled posts, the nightly database copy, contact message clean-up) until stopped.';
    }

    /**
     * @inheritDoc
     */
    public function execute(Arguments $args, ConsoleIo $io): int
    {
        $at = (string)Configure::read('Imprimatur.nightlyBackupAt', '03:30');
        // The app works in UTC; the time of day is the container's own (TZ), as people expect.
        $zone = new DateTimeZone((string)(getenv('TZ') ?: 'UTC'));
        $backups = new BackupService(keep: (int)Configure::read('Imprimatur.nightlyBackupsToKeep', 14));
        $pages = new PageCacheService();
        self::nextRun(new DateTimeImmutable('now', $zone), $at); // Fails now on a bad NIGHTLY_BACKUP_AT.

        // supervisord stops it with SIGTERM: finish a backup in progress, then exit.
        if (function_exists('pcntl_async_signals')) {
            pcntl_async_signals(true);
            $stop = function (): void {
                $this->running = false;
            };
            pcntl_signal(SIGTERM, $stop);
            pcntl_signal(SIGINT, $stop);
        }

        while ($this->running()) {
            $next = self::nextRun(new DateTimeImmutable('now', $zone), $at);
            $io->out(sprintf('scheduler: next nightly backup at %s', $next->format('Y-m-d H:i T')));
            while ($this->running() && ($wait = $next->getTimestamp() - time()) > 0) {
                $this->releaseScheduledPosts($pages, $io);
                sleep(min($wait, 60));
            }
            if (!$this->running()) {
                break;
            }
            try {
                $path = $backups->backup('nightly');
                $io->out('scheduler: ' . ($path === null ? 'nothing to back up yet' : 'nightly backup written: ' . $path));
            } catch (Throwable $e) {
                $io->err('scheduler: nightly backup failed: ' . $e->getMessage());
            }
            try {
                $deleted = (new ContactService())->purge();
                if ($deleted > 0) {
                    $io->out(sprintf('scheduler: %d old contact message%s deleted', $deleted, $deleted === 1 ? '' : 's'));
                }
            } catch (Throwable $e) {
                $io->err('scheduler: contact message clean-up failed: ' . $e->getMessage());
            }
        }

        return static::CODE_SUCCESS;
    }

    /**
     * Rebuilds the page cache if a scheduled post's date has come; a failure is logged and
     * retried a minute later.
     */
    private function releaseScheduledPosts(PageCacheService $pages, ConsoleIo $io): void
    {
        try {
            $due = $pages->nextPost();
            if ($pages->rebuildIfDue()) {
                $io->out(sprintf('scheduler: scheduled post of %s UTC released, page cache rebuilt', (string)$due));
            }
        } catch (Throwable $e) {
            $io->err('scheduler: page cache rebuild for a scheduled post failed: ' . $e->getMessage());
        }
    }

    /**
     * False once SIGTERM or SIGINT has arrived (the signal handler changes it at any time).
     *
     * @phpstan-impure
     */
    private function running(): bool
    {
        return $this->running;
    }

    /**
     * The next time of day $at (HH:MM, local time) strictly after $now.
     */
    public static function nextRun(DateTimeImmutable $now, string $at): DateTimeImmutable
    {
        if (!preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $at, $m)) {
            throw new InvalidArgumentException(sprintf('NIGHTLY_BACKUP_AT must be HH:MM, not "%s".', $at));
        }
        $next = $now->setTime((int)$m[1], (int)$m[2]);

        return $next > $now ? $next : $next->modify('+1 day');
    }
}
