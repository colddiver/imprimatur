<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\ChangesetException;
use App\Service\LineDiff;
use App\Service\MenuText;
use PHPUnit\Framework\TestCase;

class TextFormatsTest extends TestCase
{
    public function testMenuTextRoundTrip(): void
    {
        $text = "Apps | page:3\n  Example App | page:5\n  Docs | https://docs.example.test\nContact | page:9\n";
        $entries = MenuText::parse($text);
        $this->assertSame([
            ['label' => 'Apps', 'node_id' => 3, 'children' => [
                ['label' => 'Example App', 'node_id' => 5],
                ['label' => 'Docs', 'url' => 'https://docs.example.test'],
            ]],
            ['label' => 'Contact', 'node_id' => 9],
        ], $entries);
        $this->assertSame($text, MenuText::format($entries));
    }

    public function testMenuTextRejectsBadTargets(): void
    {
        $this->expectException(ChangesetException::class);
        MenuText::parse('Evil | javascript:alert(1)');
    }

    public function testMenuTextRejectsOverIndent(): void
    {
        $this->expectException(ChangesetException::class);
        MenuText::parse("A | page:1\n      B | page:2");
    }

    public function testLineDiff(): void
    {
        $diff = LineDiff::lines("a\nb\nc", "a\nB\nc\nd");
        $this->assertSame([
            ['op' => 'same', 'line' => 'a'],
            ['op' => 'del', 'line' => 'b'],
            ['op' => 'add', 'line' => 'B'],
            ['op' => 'same', 'line' => 'c'],
            ['op' => 'add', 'line' => 'd'],
        ], $diff);
    }

    public function testCompactDiffCollapsesUnchangedRuns(): void
    {
        $old = implode("\n", range(1, 20));
        $new = str_replace("\n10\n", "\nten\n", $old);
        $compact = LineDiff::compact(LineDiff::lines($old, $new), 1);
        $this->assertSame('…', $compact[0]['line']);
        $this->assertContains(['op' => 'add', 'line' => 'ten'], $compact);
        $this->assertLessThan(8, count($compact));
    }
}
