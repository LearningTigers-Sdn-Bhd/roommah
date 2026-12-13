<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

final class ArrivedEarlier
{
    public const int MAX_DAYS_BACK = 2;

    public function applies(ReservationUnit $unit, CarbonInterface $newArrival, CarbonInterface $businessDate): bool
    {
        $business = CarbonImmutable::instance($businessDate)->startOfDay();
        $arrival = CarbonImmutable::instance($newArrival)->startOfDay();

        return $unit->status === UnitStatus::Confirmed
            && $unit->stay_type !== StayType::DayUse
            && $unit->arrival_date->toDateString() <= $business->toDateString()
            && $unit->arrival_date->toDateString() >= $business->subDays(self::MAX_DAYS_BACK)->toDateString()
            && $arrival->lt($unit->arrival_date->toImmutable()->startOfDay())
            && $arrival->gte($business->subDays(self::MAX_DAYS_BACK));
    }

    public function endedBeforeToday(CarbonInterface $newDeparture, CarbonInterface $businessDate): bool
    {
        return CarbonImmutable::instance($newDeparture)->startOfDay()->lt(CarbonImmutable::instance($businessDate)->startOfDay());
    }
}
