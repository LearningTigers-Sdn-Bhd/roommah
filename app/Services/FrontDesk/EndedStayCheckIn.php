<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\ReservationUnit;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Rule for checking in a Confirmed overnight stay whose departure date equals the open business date.
 */
final class EndedStayCheckIn
{
    public function isOffered(ReservationUnit $unit, CarbonInterface $businessDate): bool
    {
        return $unit->status === UnitStatus::Confirmed
            && $unit->stay_type !== StayType::DayUse
            && $unit->departure_date->toDateString() === $businessDate->toDateString();
    }

    public function lastNight(ReservationUnit $unit): CarbonImmutable
    {
        return $unit->departure_date->toImmutable()->startOfDay()->subDay();
    }

    public function arrivedAt(ReservationUnit $unit, string $time): CarbonImmutable
    {
        $date = $time < '12:00' ? $this->lastNight($unit)->addDay() : $this->lastNight($unit);
        $timeZone = $unit->loadMissing('property.settings')->property->settings->time_zone ?? (string) config('app.timezone');

        return CarbonImmutable::parse($date->toDateString().' '.$time, $timeZone)
            ->setTimezone((string) config('app.timezone'));
    }
}
