<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Reservations\StayType;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitDayUse;
use App\Models\Reservations\UnitNight;
use App\Services\Catalogues\PolicyCharge;
use App\Services\Catalogues\PolicyChargeCalculator;
use App\Services\Catalogues\PolicyChargeInput;
use App\Services\Catalogues\PolicyChargeNight;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * Adapts a ReservationUnit's booked nights (or day-use block) into PolicyChargeInput for PolicyChargeCalculator.
 */
final class UnitPolicyFeeQuote
{
    public function __construct(private PolicyChargeCalculator $calculator) {}

    public function calculate(
        RoomRevenuePolicy $policy,
        ReservationUnit $unit,
        CarbonImmutable $businessDate,
        ?CarbonImmutable $newDeparture = null,
    ): PolicyCharge {
        $policy->loadMissing('steps');
        $property = $unit->property()->with('settings')->firstOrFail();
        $dayUse = $unit->stay_type === StayType::DayUse;

        return $this->quote($policy, $unit, $businessDate, $property->settings->currency ?? 'MYR', $newDeparture,
            $dayUse ? $unit->dayUse()->first() : null,
            $dayUse ? [] : $unit->nights()->get(['date', 'amount']));
    }

    /** Calculate without queries: callers preload policy steps and the stay's nights or day-use block. */
    public function calculateLoaded(
        RoomRevenuePolicy $policy,
        ReservationUnit $unit,
        CarbonImmutable $businessDate,
        string $currency,
        ?CarbonImmutable $newDeparture = null,
    ): PolicyCharge {
        $dayUse = $unit->stay_type === StayType::DayUse;

        return $this->quote($policy, $unit, $businessDate, $currency, $newDeparture,
            $dayUse ? $unit->dayUse : null,
            $dayUse ? [] : $unit->nights);
    }

    /** @param  iterable<UnitNight>  $nights */
    private function quote(
        RoomRevenuePolicy $policy,
        ReservationUnit $unit,
        CarbonImmutable $businessDate,
        string $currency,
        ?CarbonImmutable $newDeparture,
        ?UnitDayUse $block,
        iterable $nights,
    ): PolicyCharge {
        $booked = [];
        if ($unit->stay_type === StayType::DayUse) {
            $booked[] = new PolicyChargeNight($unit->arrival_date->toImmutable()->startOfDay(), Money::of($block->amount ?? '0.00', $currency));
        } else {
            foreach ($nights as $night) {
                $booked[] = new PolicyChargeNight($night->date->toImmutable()->startOfDay(), Money::of($night->amount, $currency));
            }
        }

        if ($booked === []) {
            $booked = [new PolicyChargeNight($unit->arrival_date->toImmutable()->startOfDay(), Money::zero($currency))];
        }

        $daysBefore = (int) $businessDate->startOfDay()->diffInDays($unit->arrival_date->toImmutable()->startOfDay(), false);

        return $this->calculator->calculate($policy, new PolicyChargeInput(
            bookedNights: $booked,
            daysBeforeArrival: max(0, $daysBefore),
            newDeparture: $newDeparture?->startOfDay(),
        ));
    }
}
