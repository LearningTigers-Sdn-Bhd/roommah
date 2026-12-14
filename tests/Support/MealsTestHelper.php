<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Actions\Meals\SeedMealPeriods;
use App\Enums\Rates\InclusionEnd;
use App\Enums\Rates\InclusionStart;
use App\Enums\Reservations\UnitStatus;
use App\Features\Meals;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\ReservationUnit;
use App\Models\User;
use Laravel\Pennant\Feature;

/**
 * A live property with Meals switched on, its default meal periods and a staff owner.
 */
final class MealsTestHelper
{
    /**
     * @return array{property: Property, staff: User}
     */
    public static function world(bool $featureOn = true): array
    {
        $property = PropertyTestHelper::createProperty(live: true);

        if ($featureOn) {
            Feature::for($property)->activate(Meals::class);
            app(SeedMealPeriods::class)($property);
        }

        return ['property' => $property, 'staff' => PropertyTestHelper::addStaff($property)];
    }

    public static function period(Property $property, string $name): MealPeriod
    {
        return MealPeriod::query()->whereBelongsTo($property)->where('name', $name)->firstOrFail();
    }

    public static function include(RatePlan $plan, MealPeriod $period, InclusionStart $start, InclusionEnd $end): RatePlanInclusion
    {
        return RatePlanInclusion::factory()->create([
            'property_id' => $plan->property_id,
            'rate_plan_id' => $plan->id,
            'meal_period_id' => $period->id,
            'starts_on' => $start,
            'ends_on' => $end,
        ]);
    }

    public static function stay(RatePlan $plan, string $arrival, string $departure, int $adults = 2, int $children = 0, UnitStatus $status = UnitStatus::Confirmed): ReservationUnit
    {
        return ReservationUnit::factory()->create([
            'property_id' => $plan->property_id,
            'rate_plan_id' => $plan->id,
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'adults' => $adults,
            'children' => $children,
            'status' => $status,
        ]);
    }
}
