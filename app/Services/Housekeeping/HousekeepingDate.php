<?php

declare(strict_types=1);

namespace App\Services\Housekeeping;

use App\Models\Property\Property;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonImmutable;

/**
 * Resolves the active operational date for housekeeping: open business date,
 * falling back to property-local today before business dates exist.
 */
final class HousekeepingDate
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    public function for(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }
}
