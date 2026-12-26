<?php

namespace App\Support;

/** Sums on the boundaries of areas, [[lat, lng], ...]. resources/js/geometry.js is the on-screen copy: change both. */
final class Shape
{
    /** Without corners that sit on the one before them, such as from a double tap. */
    public static function clean(array $shape): array
    {
        return array_values(array_filter($shape, fn ($corner, $i) => $corner !== $shape[($i ?: count($shape)) - 1], ARRAY_FILTER_USE_BOTH));
    }

    /** Square metres. */
    public static function area(array $shape): float
    {
        return abs(array_sum(array_map(fn ($e) => $e[0] * $e[3] - $e[2] * $e[1], self::edges($shape, $shape[0])))) / 2;
    }

    /** Whether the line crosses or touches itself. */
    public static function crosses(array $shape): bool
    {
        $edges = self::edges($shape, $shape[0]);
        $n = count($edges);
        for ($i = 0; $i < $n; $i++) {
            for ($j = $i + 2; $j < $n; $j++) {
                if (! ($i === 0 && $j === $n - 1) && self::meet($edges[$i], $edges[$j])) {
                    return true;
                }
            }
        }

        return false;
    }

    /** Whether two areas share ground. Areas side by side may differ by a hand's width along their common line. */
    public static function overlap(array $a, array $b): bool
    {
        [$one, $two] = [self::edges($a, $a[0]), self::edges($b, $a[0])];
        $length = array_sum(array_map(fn ($e) => hypot($e[2] - $e[0], $e[3] - $e[1]), $one));

        return self::shared($one, $two) > 0.2 * $length;
    }

    /** Square metres inside both. Between two neighbouring heights every side is straight, so the width halfway is exact. */
    private static function shared(array $one, array $two): float
    {
        $heights = array_merge(array_column($one, 1), array_column($two, 1));
        foreach ($one as [$ax, $ay, $bx, $by]) {
            foreach ($two as [$cx, $cy, $dx, $dy]) {
                $slope = ($bx - $ax) * ($dy - $cy) - ($by - $ay) * ($dx - $cx);
                if ($slope == 0) {
                    continue;
                }
                $t = (($cx - $ax) * ($dy - $cy) - ($cy - $ay) * ($dx - $cx)) / $slope;
                $u = (($cx - $ax) * ($by - $ay) - ($cy - $ay) * ($bx - $ax)) / $slope;
                if ($t > 0 && $t < 1 && $u > 0 && $u < 1) {
                    $heights[] = $ay + $t * ($by - $ay);
                }
            }
        }
        sort($heights);
        $total = 0;
        for ($i = 1; $i < count($heights); $i++) {
            $high = $heights[$i] - $heights[$i - 1];
            if ($high < 1e-6) {
                continue;
            }
            $y = $heights[$i - 1] + $high / 2;
            $other = self::spans($two, $y);
            foreach (self::spans($one, $y) as [$from, $to]) {
                foreach ($other as [$start, $end]) {
                    $total += max(0, min($to, $end) - max($from, $start)) * $high;
                }
            }
        }

        return $total;
    }

    /** The parts of a level line that are inside. */
    private static function spans(array $edges, float $y): array
    {
        $cuts = [];
        foreach ($edges as [$ax, $ay, $bx, $by]) {
            if (($ay > $y) !== ($by > $y)) {
                $cuts[] = $ax + ($y - $ay) / ($by - $ay) * ($bx - $ax);
            }
        }
        sort($cuts);

        return array_chunk($cuts, 2);
    }

    private static function meet(array $e, array $f): bool
    {
        $side = fn ($e, $x, $y) => ($e[2] - $e[0]) * ($y - $e[1]) - ($e[3] - $e[1]) * ($x - $e[0]);
        $on = fn ($e, $x, $y) => $x >= min($e[0], $e[2]) && $x <= max($e[0], $e[2]) && $y >= min($e[1], $e[3]) && $y <= max($e[1], $e[3]);
        [$a, $b, $c, $d] = [$side($f, $e[0], $e[1]), $side($f, $e[2], $e[3]), $side($e, $f[0], $f[1]), $side($e, $f[2], $f[3])];

        return ($a * $b < 0 && $c * $d < 0)
            || ($a == 0 && $on($f, $e[0], $e[1])) || ($b == 0 && $on($f, $e[2], $e[3]))
            || ($c == 0 && $on($e, $f[0], $f[1])) || ($d == 0 && $on($e, $f[2], $f[3]));
    }

    /** Every side as [x, y, x, y] in metres from a corner. An area is small enough to treat as flat. */
    private static function edges(array $shape, array $from): array
    {
        $east = 111320 * cos(deg2rad($from[0]));
        $flat = array_map(fn ($c) => [($c[1] - $from[1]) * $east, ($c[0] - $from[0]) * 110574], $shape);

        return array_map(fn ($corner, $i) => [...$corner, ...$flat[($i + 1) % count($flat)]], $flat, array_keys($flat));
    }
}
