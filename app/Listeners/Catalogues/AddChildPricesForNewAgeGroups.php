<?php

declare(strict_types=1);

namespace App\Listeners\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Catalogues\ChargingUnit;
use App\Events\Property\AgeGroupsSaved;

/**
 * A new age group needs a child price on every item that prices children.
 * The added rows are a guess, so the item is marked for review.
 */
final class AddChildPricesForNewAgeGroups
{
    public function handle(AgeGroupsSaved $event): void
    {
        $property = $event->property;
        $groupIds = $property->ageGroups()->pluck('id')->all();

        $items = $property->chargeItems()
            ->active()
            ->whereIn('charging_unit', [ChargingUnit::PerGuestNight->value, ChargingUnit::PerGuest->value])
            ->with('childPrices')
            ->get();

        foreach ($items as $item) {
            $missing = array_diff($groupIds, $item->childPrices->pluck('property_age_group_id')->all());
            if ($missing === []) {
                continue;
            }

            foreach ($missing as $groupId) {
                $item->childPrices()->create([
                    'property_age_group_id' => $groupId,
                    'pricing' => $item->default_amount === null ? AgeBandPricing::Free : AgeBandPricing::Percent,
                    'value' => $item->default_amount === null ? null : '100.00',
                ]);
            }

            $item->update(['needs_child_price_review' => true]);
        }
    }
}
