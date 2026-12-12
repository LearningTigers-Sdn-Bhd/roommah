<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\PricingBasis;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Checks that every active room type keeps at least one active linked nightly rate plan.
 */
final class RatePlanCoverage
{
    /**
     * The IDs of the property's active room types that a plan with this pricing basis can sell.
     *
     * @return list<int>
     */
    public function sellableRoomTypeIds(int $propertyId, PricingBasis $basis): array
    {
        return array_values(array_map(
            intval(...),
            RoomType::query()
                ->where('property_id', $propertyId)
                ->active()
                ->get()
                ->filter(static fn (RoomType $roomType): bool => $basis->fits($roomType->sell_unit))
                ->pluck('id')
                ->all(),
        ));
    }

    /**
     * Active room types that would be left with no active nightly plan if this plan stopped selling them.
     * Pass the room types the plan keeps, or null when the plan is archived and keeps none.
     *
     * @param  list<int>|null  $keepRoomTypeIds
     * @return Collection<int, RoomType>
     */
    public function stranded(RatePlan $plan, ?array $keepRoomTypeIds = null): Collection
    {
        if ($plan->pricing_basis === PricingBasis::DayUse) {
            return new Collection;
        }

        return RoomType::query()
            ->where('property_id', $plan->property_id)
            ->active()
            ->whereHas('ratePlans', static fn ($query) => $query->whereKey($plan->id))
            ->when($keepRoomTypeIds !== null, static fn ($query) => $query->whereNotIn('id', $keepRoomTypeIds))
            ->whereDoesntHave('ratePlans', static fn ($query) => $query->active()->nightly()->whereKeyNot($plan->id))
            ->ordered()
            ->get();
    }

    /**
     * The staff message for room types that would be stranded, or null when none would be.
     *
     * @param  list<int>|null  $keepRoomTypeIds
     */
    public function message(RatePlan $plan, ?array $keepRoomTypeIds = null): ?string
    {
        $names = $this->stranded($plan, $keepRoomTypeIds)->pluck('name')->all();

        if ($names === []) {
            return null;
        }

        return __(':names would have no rate plan. Link another plan first.', [
            'names' => Arr::join($names, ', ', __(' and ')),
        ]);
    }
}
