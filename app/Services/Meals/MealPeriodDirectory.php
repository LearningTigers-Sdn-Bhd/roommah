<?php

declare(strict_types=1);

namespace App\Services\Meals;

use App\Data\Meals\MealPeriodData;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;

final class MealPeriodDirectory
{
    /**
     * The property's periods, active and inactive, in start time order.
     *
     * @return list<MealPeriodData>
     */
    public function forProperty(Property $property): array
    {
        return array_values(MealPeriod::query()
            ->whereBelongsTo($property)
            ->ordered()
            ->get()
            ->map(MealPeriodData::fromModel(...))
            ->all());
    }
}
