<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;

/**
 * The date "today" for a property: its open business date, or the property's own calendar
 * date before the first audit has opened one.
 */
final class PropertyBusinessDate
{
    public function __construct(
        private readonly CurrentBusinessDate $currentBusinessDate,
        private readonly PropertyToday $propertyToday,
    ) {}

    public function date(Property $property): CarbonImmutable
    {
        $date = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);

        // Straight dates in the database are midnight in the app time zone. Return the property's
        // calendar day the same way, so comparisons never shift by the property's UTC offset.
        return CarbonImmutable::parse($date->toDateString(), (string) config('app.timezone'))->startOfDay();
    }
}
