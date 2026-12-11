<?php

declare(strict_types=1);

namespace App\Services\BusinessDates;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;

final class FirstBusinessDate
{
    public function date(Property $property): ?CarbonImmutable
    {
        $date = $property->businessDates()->min('date');

        return is_string($date) ? CarbonImmutable::parse($date)->startOfDay() : null;
    }
}
