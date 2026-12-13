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

    public function for(Property $property): CarbonImmutable
    {
        return $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
    }
}
