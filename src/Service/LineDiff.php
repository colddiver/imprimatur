<?php
declare(strict_types=1);

namespace App\Service;

/**
 * A line diff (longest common subsequence) for reviewing page text in a changeset.
 */
final class LineDiff
{
    /**
     * @return list<array{op: string, line: string}> op is `same`, `add` or `del`.
     */
    public static function lines(string $old, string $new): array
    {
        $a = $old === '' ? [] : explode("\n", rtrim($old, "\n"));
        $b = $new === '' ? [] : explode("\n", rtrim($new, "\n"));
        $n = count($a);
        $m = count($b);
        if ($n * $m > 4_000_000) {
            // Too large to align; show it as replaced.
            return array_merge(
                array_map(fn(string $l): array => ['op' => 'del', 'line' => $l], $a),
                array_map(fn(string $l): array => ['op' => 'add', 'line' => $l], $b),
            );
        }

        $lcs = array_fill(0, $n + 1, array_fill(0, $m + 1, 0));
        for ($i = $n - 1; $i >= 0; $i--) {
            for ($j = $m - 1; $j >= 0; $j--) {
                $lcs[$i][$j] = $a[$i] === $b[$j]
                    ? $lcs[$i + 1][$j + 1] + 1
                    : max($lcs[$i + 1][$j], $lcs[$i][$j + 1]);
            }
        }

        $out = [];
        $i = 0;
        $j = 0;
        while ($i < $n && $j < $m) {
            if ($a[$i] === $b[$j]) {
                $out[] = ['op' => 'same', 'line' => $a[$i]];
                $i++;
                $j++;
            } elseif ($lcs[$i + 1][$j] >= $lcs[$i][$j + 1]) {
                $out[] = ['op' => 'del', 'line' => $a[$i++]];
            } else {
                $out[] = ['op' => 'add', 'line' => $b[$j++]];
            }
        }
        while ($i < $n) {
            $out[] = ['op' => 'del', 'line' => $a[$i++]];
        }
        while ($j < $m) {
            $out[] = ['op' => 'add', 'line' => $b[$j++]];
        }

        return $out;
    }

    /**
     * Keeps changed lines and $context unchanged lines around them; long unchanged runs become
     * a single `…` line.
     *
     * @param list<array{op: string, line: string}> $diff
     * @return list<array{op: string, line: string}>
     */
    public static function compact(array $diff, int $context = 2): array
    {
        $keep = [];
        $last = count($diff) - 1;
        foreach ($diff as $i => $entry) {
            if ($entry['op'] !== 'same') {
                $end = min($last, $i + $context);
                for ($k = max(0, $i - $context); $k <= $end; $k++) {
                    $keep[$k] = true;
                }
            }
        }
        $out = [];
        $skipped = false;
        foreach ($diff as $i => $entry) {
            if (isset($keep[$i])) {
                $out[] = $entry;
                $skipped = false;
            } elseif (!$skipped) {
                $out[] = ['op' => 'same', 'line' => '…'];
                $skipped = true;
            }
        }

        return $out;
    }
}
