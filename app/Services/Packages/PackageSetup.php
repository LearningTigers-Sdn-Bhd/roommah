<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Features\Facilities;
use App\Features\Meals;
use App\Models\Facilities\Facility;
use App\Models\Meals\MealPeriod;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanInclusion;
use App\Models\User;
use App\Services\Staff\StaffProperties;
use Laravel\Pennant\Feature;

final class PackageSetup
{
    public function __construct(private PackageItinerary $itinerary, private StaffProperties $staff) {}

    /** @return array<string,mixed> */
    public function partnerPlans(User $actor, Property $property, int $id): array
    {
        $partner = $this->itinerary->partner($actor, $property, $id);

        return ['plans' => RatePlan::query()->where('property_id', $partner->id)->active()->whereNull('fixed_nights')
            ->where('is_complimentary', true)->orderBy('name')->get(['id', 'name'])->toArray()];
    }

    /** @return array<string,mixed> */
    public function read(RatePlan $plan, User $actor): array
    {
        $scope = fn ($query) => $query->where('property_id', $plan->property_id)->where('rate_plan_id', $plan->id);

        return [
            'seller' => $plan->property->only(['id', 'name']),
            'partners' => $plan->property->property_group_id === null ? [] : Property::query()
                ->where('property_group_id', $plan->property->property_group_id)->whereKeyNot($plan->property_id)
                ->whereIn('id', $this->staff->activePropertyIds($actor))->orderBy('name')->get(['id', 'name']),
            'rooms' => $plan->roomTypes()->where('room_types.property_id', $plan->property_id)->get(['room_types.id', 'room_types.name']),
            'ages' => $plan->property->ageGroups()->orderBy('min_age')->get(['id', 'label']),
            'items' => $plan->property->chargeItems()->orderBy('name')->get(['id', 'name']),
            'meals' => Feature::for($plan->property)->active(Meals::class) ? MealPeriod::query()
                ->where('property_id', $plan->property_id)->ordered()->get(['id', 'name', 'active']) : [],
            'facilities' => Feature::for($plan->property)->active(Facilities::class) ? Facility::query()
                ->where('property_id', $plan->property_id)->with(['sessions' => fn ($query) => $query->where('property_id', $plan->property_id)->ordered()])
                ->orderBy('name')->get(['id', 'name', 'active']) : [],
            'legs' => $this->itinerary->legs($plan),
            'plan' => $plan->only(['id', 'name', 'fixed_nights', 'package_unit', 'parent_rate_plan_id', 'tour_facility_id', 'extra_adult_amount', 'extra_child_amount', 'single_supplement', 'single_supplement_percent', 'bed_single_supplement_percent', 'child_with_one_adult_pays_adult', 'drop_out_pricing']),
            'prices' => $scope($plan->packagePrices())->with('childAmounts')->orderBy('arrival_from')->get(),
            'activities' => $scope($plan->activities())->orderBy('position')->get(),
            'inclusions' => $scope(RatePlanInclusion::query())->orderBy('position')->get(),
        ];
    }
}
