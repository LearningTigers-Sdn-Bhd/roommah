<?php

declare(strict_types=1);

namespace App\Actions\Meals;

use App\Enums\Meals\DefaultMealPeriod;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SeedMealPeriods
{
    /**
     * Create Breakfast, Lunch and Dinner when the property has no meal period yet. A property that already has periods
     * keeps every change its owner made.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if (MealPeriod::query()->whereBelongsTo($locked)->exists()) {
                return;
            }

            foreach (DefaultMealPeriod::cases() as $default) {
                $period = new MealPeriod([
                    'name' => $default->label(),
                    'meal_type' => $default->mealType(),
                    'starts_at' => $default->startsAt(),
                    'ends_at' => $default->endsAt(),
                    'active' => true,
                ]);
                $period->property_id = $locked->id;
                $period->save();
            }
        });
    }
}
