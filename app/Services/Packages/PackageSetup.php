<?php

declare(strict_types=1);

namespace App\Services\Packages;

use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanInclusion;

final class PackageSetup
{
    public function __construct(private PackageItinerary $itinerary) {}

    /** @return array<string,mixed> */
    public function read(RatePlan $plan): array
    {
        $scope = fn ($query) => $query->where('property_id', $plan->property_id)->where('rate_plan_id', $plan->id);

        return [
            'legs' => $this->itinerary->legs($plan),
            'plan' => $plan->only(['id', 'name', 'fixed_nights', 'package_unit', 'parent_rate_plan_id', 'tour_facility_id', 'extra_adult_amount', 'extra_child_amount', 'single_supplement', 'single_supplement_percent', 'bed_single_supplement_percent', 'child_with_one_adult_pays_adult', 'drop_out_pricing']),
            'prices' => $scope($plan->packagePrices())->with('childAmounts')->orderBy('arrival_from')->get(),
            'activities' => $scope($plan->activities())->orderBy('position')->get(),
            'inclusions' => $scope(RatePlanInclusion::query())->orderBy('position')->get(),
        ];
    }
}
