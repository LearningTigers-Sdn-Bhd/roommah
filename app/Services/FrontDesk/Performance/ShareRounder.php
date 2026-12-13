<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

/**
 * Whole-percent shares summing to exactly 100 using the largest-remainder method with deterministic tie-breaking.
 */
final class ShareRounder
{
    /**
     * @param  list<int>  $counts
     * @return list<int>
     */
    public function percentages(array $counts): array
    {
        $total = array_sum($counts);

        if ($total <= 0) {
            return array_fill(0, count($counts), 0);
        }

        $shares = [];
        $remainders = [];

        foreach ($counts as $index => $count) {
            $shares[$index] = intdiv($count * 100, $total);
            $remainders[$index] = ($count * 100) % $total;
        }

        $left = 100 - array_sum($shares);
        $order = array_keys($counts);
        usort($order, static fn (int $a, int $b): int => [$remainders[$b], $counts[$b], $a] <=> [$remainders[$a], $counts[$a], $b]);

        foreach (array_slice($order, 0, $left) as $index) {
            $shares[$index]++;
        }

        return array_values($shares);
    }
}
