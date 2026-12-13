<?php

declare(strict_types=1);

namespace App\Services\GuestRequests;

use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;

final class GuestRequestDay
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    public function editableDate(Property $property, bool $lock = false): ?string
    {
        $dates = $property->businessDates()->current();
        $current = ($lock ? $dates->sharedLock() : $dates)->first();
        if ($current !== null) {
            return $current->date->toDateString();
        }

        // The calendar fallback is only safe before the first business date.
        return $property->businessDates()->exists() ? null : $this->propertyToday->date($property)->toDateString();
    }

    public function for(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }
}
