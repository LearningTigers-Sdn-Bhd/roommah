<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;

/**
 * Today's calendar date and current moment in the property's configured time zone.
 */
final class PropertyToday
{
    public function date(Property $property): CarbonImmutable
    {
        return $this->now($property)->startOfDay();
    }

    public function now(Property $property): CarbonImmutable
    {
        return CarbonImmutable::now($this->timeZone($property));
    }

    public function timeZone(Property $property): string
    {
        $timeZone = $property->settings()->value('time_zone');

        return is_string($timeZone) && $timeZone !== '' ? $timeZone : (string) config('app.timezone');
    }
}
