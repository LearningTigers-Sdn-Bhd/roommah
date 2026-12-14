<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\OwnerMonthSummaryData;
use App\Enums\Owners\OwnerNightState;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;

/**
 * An owner's year or month in nights: owned, blocked, booked and the occupancy of what could be sold. Amounts are the
 * stored nightly amounts and only filled in when the property shows amounts to owners. Never a payout.
 */
final class OwnerSummary
{
    public function __construct(private readonly OwnerNightFacts $facts) {}

    /**
     * @return list<OwnerMonthSummaryData>
     */
    public function year(UnitOwnerScope $scope, int $year, bool $showAmounts): array
    {
        $first = CarbonImmutable::create($year, 1, 1)->startOfDay();

        return $this->months($scope, $first, 12, $showAmounts);
    }

    public function month(UnitOwnerScope $scope, CarbonImmutable $date, bool $showAmounts): OwnerMonthSummaryData
    {
        return $this->months($scope, $date->startOfMonth(), 1, $showAmounts)[0];
    }

    /**
     * @return non-empty-list<OwnerMonthSummaryData>
     */
    private function months(UnitOwnerScope $scope, CarbonImmutable $first, int $count, bool $showAmounts): array
    {
        $last = $first->addMonths($count)->subDay()->startOfDay();
        $facts = $this->facts->forRange($scope, $first, $last, $showAmounts);
        $roomIds = $scope->roomIds();
        $summaries = [];

        for ($offset = 0; $offset < $count; $offset++) {
            $start = $first->addMonths($offset);
            $owned = $blocked = $booked = 0;
            $amount = BigDecimal::of('0.00');

            foreach (CarbonPeriodImmutable::create($start, $start->endOfMonth()->startOfDay()) as $day) {
                $date = $day->toDateString();

                foreach ($roomIds as $roomId) {
                    $state = $facts->state($roomId, $date);

                    if ($state === OwnerNightState::NotOwned) {
                        continue;
                    }

                    $owned++;

                    if ($state === OwnerNightState::Booked) {
                        $booked++;
                        $amount = $showAmounts ? $amount->plus($facts->booked[$roomId][$date] ?? '0') : $amount;
                    } elseif ($state !== OwnerNightState::Free) {
                        $blocked++;
                    }
                }
            }

            $sellable = $owned - $blocked;
            $summaries[] = new OwnerMonthSummaryData(
                month: $start->format('Y-m'),
                nightsOwned: $owned,
                nightsBlocked: $blocked,
                nightsBooked: $booked,
                occupancyPercent: $sellable > 0 ? (int) round($booked * 100 / $sellable) : null,
                amount: $showAmounts ? (string) $amount->toScale(2) : null,
            );
        }

        assert($summaries !== []);

        return $summaries;
    }
}
