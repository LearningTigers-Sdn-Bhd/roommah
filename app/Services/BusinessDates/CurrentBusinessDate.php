<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

use App\Models\BusinessDates\BusinessDate;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;

final class CurrentBusinessDate
{
    public function get(Property $property): ?BusinessDate
    {
        return $property->businessDates()->current()->first();
    }

    public function date(Property $property): ?CarbonImmutable
    {
        $businessDate = $this->get($property);

        return $businessDate instanceof BusinessDate
            ? CarbonImmutable::parse($businessDate->date->toDateString())->startOfDay()
            : null;
    }
}
