<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Enums\Reservations\StayType;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;

/**
 * Resolves the effective front-desk operating day, distinguishing pending (1 day behind) vs overdue (>=2 days behind) night audit.
 */
final class StayDay
{
    public function __construct(private PropertyToday $propertyToday) {}

    public function isAuditPending(Property $property, CarbonImmutable $businessDate): bool
    {
        $today = $this->propertyToday->date($property->loadMissing('settings'));

        return $today->toDateString() === $businessDate->addDay()->toDateString();
    }

    public function isAuditOverdue(Property $property, CarbonImmutable $businessDate): bool
    {
        return $this->propertyToday->date($property->loadMissing('settings'))->toDateString() > $businessDate->addDay()->toDateString();
    }

    public function forCheckOut(Property $property, CarbonImmutable $businessDate): CarbonImmutable
    {
        return $this->isAuditPending($property, $businessDate) ? $businessDate->addDay() : $businessDate;
    }

    public function forCheckIn(ReservationUnit $unit, CarbonImmutable $businessDate): CarbonImmutable
    {
        if ($unit->stay_type === StayType::DayUse) {
            return $businessDate;
        }

        $calendar = $businessDate->addDay();

        if ($unit->arrival_date->toDateString() !== $calendar->toDateString()) {
            return $businessDate;
        }

        return $this->isAuditPending($unit->loadMissing('property.settings')->property, $businessDate)
            ? $calendar
            : $businessDate;
    }
}
