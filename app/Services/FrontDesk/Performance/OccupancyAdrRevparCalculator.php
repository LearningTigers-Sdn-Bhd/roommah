<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Shared Occupancy, ADR, and RevPAR calculator reusable by both Dashboard Performance (Phase 11)
 * and Reports (Phase 14). Always aggregates from underlying totals (never averages daily percentages)
 * and returns null whenever a denominator or required statistic is unavailable.
 */
final class OccupancyAdrRevparCalculator
{
    /**
     * Computes period KPIs from underlying daily totals.
     *
     * @param  list<DailyStatRow>  $rows
     * @return array{
     *     available_units: int,
     *     sold_units: int,
     *     paid_sold_units: int,
     *     room_revenue: string,
     *     occupancy_percent: float|null,
     *     occupancy_unrounded: float|null,
     *     adr: string|null,
     *     revpar: string|null,
     * }
     */
    public function aggregate(array $rows): array
    {
        $available = 0;
        $sold = 0;
        $paidSold = 0;
        $revenue = BigDecimal::zero();

        foreach ($rows as $row) {
            $available += $row->availableUnits;
            $sold += $row->soldUnits;
            $paidSold += $row->paidSoldUnits;
            $revenue = $revenue->plus($row->roomRevenue);
        }

        $occupancyUnrounded = $available > 0 ? ($sold / $available) * 100.0 : null;
        $occupancy = $occupancyUnrounded !== null ? round($occupancyUnrounded, 1) : null;
        $adr = $paidSold > 0 ? (string) $revenue->dividedBy($paidSold, 2, RoundingMode::HalfUp) : null;
        $revpar = $available > 0 ? (string) $revenue->dividedBy($available, 2, RoundingMode::HalfUp) : null;

        return [
            'available_units' => $available,
            'sold_units' => $sold,
            'paid_sold_units' => $paidSold,
            'room_revenue' => (string) $revenue->toScale(2, RoundingMode::HalfUp),
            'occupancy_percent' => $occupancy,
            'occupancy_unrounded' => $occupancyUnrounded,
            'adr' => $adr,
            'revpar' => $revpar,
        ];
    }

    /**
     * Computes comparison deltas from unrounded period aggregates.
     *
     * @param  array{available_units: int, sold_units: int, paid_sold_units: int, room_revenue: string, occupancy_percent: float|null, occupancy_unrounded: float|null, adr: string|null, revpar: string|null}  $current
     * @param  array{available_units: int, sold_units: int, paid_sold_units: int, room_revenue: string, occupancy_percent: float|null, occupancy_unrounded: float|null, adr: string|null, revpar: string|null}  $previous
     * @return array{occupancy_points: float|null, adr_percent: float|null, revpar_percent: float|null}
     */
    public function compare(array $current, array $previous): array
    {
        $occDelta = ($current['occupancy_unrounded'] !== null && $previous['occupancy_unrounded'] !== null)
            ? round($current['occupancy_unrounded'] - $previous['occupancy_unrounded'], 1)
            : null;

        return [
            'occupancy_points' => $occDelta,
            'adr_percent' => $this->percentChange($current['adr'], $previous['adr']),
            'revpar_percent' => $this->percentChange($current['revpar'], $previous['revpar']),
        ];
    }

    private function percentChange(?string $current, ?string $previous): ?float
    {
        if ($current === null || $previous === null) {
            return null;
        }

        $prev = BigDecimal::of($previous);

        if ($prev->isZero()) {
            return null;
        }

        $curr = BigDecimal::of($current);
        $ratio = $curr->minus($prev)->dividedBy($prev, 6, RoundingMode::HalfUp)->multipliedBy(100);

        return round($ratio->toFloat(), 1);
    }
}
