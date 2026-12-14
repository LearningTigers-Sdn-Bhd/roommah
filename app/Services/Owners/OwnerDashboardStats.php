<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerDashboardStatsData;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The dashboard figures of the current business month, from the same facts as the calendar and the summary.
 */
final class OwnerDashboardStats
{
    public function __construct(
        private readonly OwnerSummary $summary,
        private readonly OwnerNightFacts $facts,
    ) {}

    public function for(UnitOwnerScope $scope, CarbonImmutable $today, bool $showAmounts): OwnerDashboardStatsData
    {
        $month = $this->summary->month($scope, $today, $showAmounts);

        return new OwnerDashboardStatsData(
            nightsBookedThisMonth: $month->nightsBooked,
            occupancyPercentThisMonth: $month->occupancyPercent,
            arrivalsNext7Days: $this->arrivals($scope, $today),
            amountThisMonth: $month->amount,
        );
    }

    /**
     * Rooms booked on each night of the month, for the dashboard chart.
     *
     * @return list<array{date: string, booked: int}>
     */
    public function nightlyBookings(UnitOwnerScope $scope, CarbonImmutable $today): array
    {
        $start = $today->startOfMonth();
        $end = $today->endOfMonth()->startOfDay();
        $facts = $this->facts->forRange($scope, $start, $end);
        $nights = [];

        foreach (CarbonPeriodImmutable::create($start, $end) as $day) {
            $date = $day->toDateString();
            $nights[] = ['date' => $date, 'booked' => count(array_filter($facts->booked, static fn (array $dates): bool => array_key_exists($date, $dates)))];
        }

        return $nights;
    }

    /**
     * Stays whose first owned night falls from today to six days after.
     */
    private function arrivals(UnitOwnerScope $scope, CarbonImmutable $today): int
    {
        if ($scope->roomIds() === []) {
            return 0;
        }

        $stays = $scope->nights()
            ->where('reservation_units.arrival_date', '<=', $today->addDays(6)->toDateString())
            ->where('reservation_units.departure_date', '>', $today->toDateString())
            ->where('unit_nights.date', '<=', $today->addDays(6)->toDateString())
            ->select('unit_nights.reservation_unit_id', 'unit_nights.room_id')
            ->groupBy('unit_nights.reservation_unit_id', 'unit_nights.room_id')
            ->havingRaw('min(unit_nights.date) >= ?', [$today->toDateString()]);

        return DB::query()->fromSub($stays, 'arrivals')->count();
    }
}
