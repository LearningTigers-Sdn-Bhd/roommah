<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Reservations\StayType;
use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Reservations\ReservationUnit;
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
        $currency = $property->settings->currency ?? 'MYR';

        if ($unit->stay_type === StayType::DayUse) {
            $block = $unit->dayUse()->first();
            $amount = $block !== null ? (string) $block->amount : '0.00';
            $booked = [new PolicyChargeNight($unit->arrival_date->toImmutable()->startOfDay(), Money::of($amount, $currency))];
        } else {
            $booked = $unit->nights()
                ->orderBy('date')
                ->get(['date', 'amount'])
                ->map(static fn (UnitNight $night): PolicyChargeNight => new PolicyChargeNight(
                    $night->date->toImmutable()->startOfDay(),
                    Money::of((string) $night->amount, $currency),
                ))
                ->all();
        }

        if ($booked === []) {
            $booked = [new PolicyChargeNight($unit->arrival_date->toImmutable()->startOfDay(), Money::zero($currency))];
        }

        $daysBefore = (int) $businessDate->startOfDay()->diffInDays($unit->arrival_date->toImmutable()->startOfDay(), false);

        return $this->calculator->calculate($policy, new PolicyChargeInput(
            bookedNights: array_values($booked),
            daysBeforeArrival: max(0, $daysBefore),
            newDeparture: $newDeparture?->startOfDay(),
        ));
    }
}
