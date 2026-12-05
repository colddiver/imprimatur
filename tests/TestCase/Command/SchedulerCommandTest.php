<?php
declare(strict_types=1);

namespace App\Test\TestCase\Command;

use App\Command\SchedulerCommand;
use DateTimeImmutable;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

class SchedulerCommandTest extends TestCase
{
    public function testNextRunIsLaterToday(): void
    {
        $next = SchedulerCommand::nextRun(new DateTimeImmutable('2026-11-30 01:00:00'), '03:30');
        $this->assertSame('2026-11-30 03:30', $next->format('Y-m-d H:i'));
    }

    public function testNextRunIsTomorrowOnceTimeHasPassed(): void
    {
        $next = SchedulerCommand::nextRun(new DateTimeImmutable('2026-11-30 03:30:00'), '03:30');
        $this->assertSame('2026-12-01 03:30', $next->format('Y-m-d H:i'));
    }

    public function testRejectsBadTime(): void
    {
        $this->expectException(InvalidArgumentException::class);
        SchedulerCommand::nextRun(new DateTimeImmutable(), '3am');
    }
}
