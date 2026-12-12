<?php

declare(strict_types=1);

namespace App\Listeners\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Events\Property\AgeGroupsSaved;

/**
 * A new age group gets a Free child price on every active per-guest rate plan and flags it for review.
 */
final class AddRatePlanChildPricesForNewAgeGroups
{
    public function handle(AgeGroupsSaved $event): void
    {
        $property = $event->property;
        $groupIds = $property->ageGroups()->pluck('id')->all();

        $plans = $property->ratePlans()
            ->active()
            ->usingChildPrices()
            ->with('childPrices')
            ->get();

        foreach ($plans as $plan) {
            $existingIds = $plan->childPrices->pluck('property_age_group_id')->all();
            $missing = array_diff($groupIds, $existingIds);

            if ($missing === []) {
                continue;
            }

            foreach ($missing as $groupId) {
                $plan->childPrices()->create([
                    'property_age_group_id' => (int) $groupId,
                    'pricing' => AgeBandPricing::Free,
                    'value' => null,
                ]);
            }

            $plan->forceFill(['needs_child_price_review' => true])->save();
        }
    }
}
