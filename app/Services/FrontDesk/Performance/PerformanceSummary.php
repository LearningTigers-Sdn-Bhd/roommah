<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use App\Enums\Reservations\UnitStatus;
use App\Models\Property\Property;
use App\Models\Reservations\UnitNight;
use Carbon\CarbonImmutable;

/**
 * Orchestrates the Dashboard Performance summary (Occupancy, ADR, RevPAR, trends, comparison,
 * lead time, channel mix, and earliest reporting date) in a fixed query count independent of period length.
 */
final class PerformanceSummary
{
    public function __construct(
        private AuditedDailyStatsProvider $auditedStats,
        private OccupancyAdrRevparCalculator $calculator,
        private LeadTimeMetrics $leadTime,
        private ChannelMixMetrics $channelMix,
    ) {}

    public function earliestDate(Property $property): ?CarbonImmutable
    {
        $fromStats = $this->auditedStats->earliestDate($property);

        $firstNightRaw = UnitNight::query()
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', [UnitStatus::Confirmed->value, UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->min('unit_nights.date');

        $fromNights = is_string($firstNightRaw) ? CarbonImmutable::parse($firstNightRaw)->startOfDay() : null;

        if ($fromStats === null) {
            return $fromNights;
        }

        if ($fromNights === null) {
            return $fromStats;
        }

        return $fromStats->lt($fromNights) ? $fromStats : $fromNights;
    }

    /**
     * @return array<string, mixed>
     */
    public function forPeriod(Property $property, PerformancePeriod $period): array
    {
        $currentStats = $this->auditedStats->forRange($property, $period->from, $period->to);
        $previousStats = $this->auditedStats->forRange($property, $period->previousFrom, $period->previousTo);

        $currentAgg = $this->calculator->aggregate(array_values($currentStats));
        $previousAgg = $this->calculator->aggregate(array_values($previousStats));
        $comparison = $this->calculator->compare($currentAgg, $previousAgg);

        $leadCurrent = $this->leadTime->forRange($property, $period->from, $period->to);
        $leadPrevious = $this->leadTime->forRange($property, $period->previousFrom, $period->previousTo);
        $leadDelta = ($leadCurrent['average_unrounded'] !== null && $leadPrevious['average_unrounded'] !== null)
            ? (int) round($leadCurrent['average_unrounded'] - $leadPrevious['average_unrounded'])
            : null;

        $channelMix = $this->channelMix->forRange($property, $period->from, $period->to);

        return [
            'period' => $period->toArray(),
            'has_audited_stats' => $currentStats !== [],
            'kpis' => [
                'occupancy_percent' => $currentStats === [] ? null : $currentAgg['occupancy_percent'],
                'adr' => $currentStats === [] ? null : $currentAgg['adr'],
                'revpar' => $currentStats === [] ? null : $currentAgg['revpar'],
                'room_revenue' => $currentStats === [] ? null : $currentAgg['room_revenue'],
                'available_units' => $currentStats === [] ? null : $currentAgg['available_units'],
                'sold_units' => $currentStats === [] ? null : $currentAgg['sold_units'],
                'paid_sold_units' => $currentStats === [] ? null : $currentAgg['paid_sold_units'],
            ],
            'comparison' => [
                'occupancy_points' => ($currentStats === [] || $previousStats === []) ? null : $comparison['occupancy_points'],
                'adr_percent' => ($currentStats === [] || $previousStats === []) ? null : $comparison['adr_percent'],
                'revpar_percent' => ($currentStats === [] || $previousStats === []) ? null : $comparison['revpar_percent'],
                'lead_time_days' => $leadDelta,
            ],
            'trend' => $this->trend($period, $currentStats),
            'lead_time' => $leadCurrent,
            'channel_mix' => $channelMix,
        ];
    }

    /**
     * @param  array<string, DailyStatRow>  $stats
     * @return list<array{key: string, occupancy_percent: float|null, adr: string|null, revpar: string|null}>
     */
    private function trend(PerformancePeriod $period, array $stats): array
    {
        if (! $period->groupsByMonth) {
            $points = [];
            for ($cursor = $period->from; $cursor->lte($period->to); $cursor = $cursor->addDay()) {
                $dateKey = $cursor->toDateString();
                $row = $stats[$dateKey] ?? null;
                $agg = $row !== null ? $this->calculator->aggregate([$row]) : null;

                $points[] = [
                    'key' => $dateKey,
                    'occupancy_percent' => $agg['occupancy_percent'] ?? null,
                    'adr' => $agg['adr'] ?? null,
                    'revpar' => $agg['revpar'] ?? null,
                ];
            }

            return $points;
        }

        // Group by Y-m month using aggregate totals (never averaging daily percentages).
        $grouped = [];
        foreach ($stats as $row) {
            $monthKey = substr($row->date, 0, 7);
            $grouped[$monthKey][] = $row;
        }

        $points = [];
        for ($cursor = $period->from->startOfMonth(); $cursor->lte($period->to); $cursor = $cursor->addMonthNoOverflow()) {
            $monthKey = $cursor->format('Y-m');
            $monthRows = $grouped[$monthKey] ?? [];
            $agg = $monthRows !== [] ? $this->calculator->aggregate($monthRows) : null;

            $points[] = [
                'key' => $monthKey,
                'occupancy_percent' => $agg['occupancy_percent'] ?? null,
                'adr' => $agg['adr'] ?? null,
                'revpar' => $agg['revpar'] ?? null,
            ];
        }

        return $points;
    }
}
