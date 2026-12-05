<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ChangesetService;
use PHPUnit\Framework\TestCase;

/**
 * Positions after a drag and drop: only the pages that really moved change.
 */
class ArrangeTest extends TestCase
{
    public function testOrderUnchangedKeepsEveryPosition(): void
    {
        $this->assertSame([1 => 0, 2 => 1, 3 => 2], ChangesetService::positions([1, 2, 3], [1 => 0, 2 => 1, 3 => 2]));
    }

    public function testOnePageDraggedToTheTopOnlyMovesIt(): void
    {
        $positions = ChangesetService::positions([3, 1, 2], [1 => 10, 2 => 20, 3 => 30]);
        $this->assertSame([1 => 10, 2 => 20], array_intersect_key($positions, [1 => 0, 2 => 0]));
        $this->assertLessThan(10, $positions[3]);
    }

    public function testAPageFromElsewhereFitsInAGap(): void
    {
        $positions = ChangesetService::positions([1, 9, 2], [1 => 10, 9 => null, 2 => 20]);
        $this->assertSame(10, $positions[1]);
        $this->assertSame(20, $positions[2]);
        $this->assertGreaterThan(10, $positions[9]);
        $this->assertLessThan(20, $positions[9]);
    }

    public function testNoGapRenumbersEverything(): void
    {
        $this->assertSame([1 => 10, 9 => 20, 2 => 30], ChangesetService::positions([1, 9, 2], [1 => 0, 9 => null, 2 => 1]));
    }

    public function testAPageMovedToTheEnd(): void
    {
        $positions = ChangesetService::positions([2, 3, 1], [1 => 0, 2 => 1, 3 => 2]);
        $this->assertSame([2 => 1, 3 => 2], array_intersect_key($positions, [2 => 0, 3 => 0]));
        $this->assertGreaterThan(2, $positions[1]);
    }
}
