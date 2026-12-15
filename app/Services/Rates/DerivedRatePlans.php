<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\PricingBasis;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * Determines eligible parents, active followers, and guard messages for derived rate plans.
 */
final class DerivedRatePlans
{
    /**
     * Eligible active same-property parents for `$plan`, one level deep.
     *
     * @return Collection<int, RatePlan>
     */
    public function eligibleParents(RatePlan $plan): Collection
    {
        if ($plan->pricing_basis === PricingBasis::DayUse || $this->followers($plan)->isNotEmpty()) {
            return new Collection;
        }

        $sold = $plan->roomTypes()->active()->pluck('room_types.id')->all();

        return RatePlan::query()
            ->with('roomTypes')
            ->where('property_id', $plan->property_id)
            ->active()
            ->whereKeyNot($plan->id)
            ->whereNull('parent_rate_plan_id')
            ->where('pricing_basis', $plan->pricing_basis->value)->where('fixed_nights', $plan->fixed_nights)->where('package_unit', $plan->package_unit)
            ->ordered()
            ->get()
            ->filter(static fn (RatePlan $parent): bool => array_diff($sold, $parent->roomTypes->pluck('id')->all()) === [])
            ->values();
    }

    public function cannotFollowReason(RatePlan $plan): ?string
    {
        if ($plan->pricing_basis === PricingBasis::DayUse) {
            return (string) __('Day use plans set their own prices.');
        }

        $followers = $this->followers($plan)->pluck('name')->all();

        if ($followers !== []) {
            return trans_choice(
                '{1} :names follows this plan, so it needs its own prices.|[2,*] :names follow this plan, so it needs its own prices.',
                count($followers),
                ['names' => Arr::join($followers, ', ', __(' and '))],
            );
        }

        $others = RatePlan::query()
            ->where('property_id', $plan->property_id)
            ->active()
            ->whereKeyNot($plan->id)
            ->exists();

        if (! $others) {
            return (string) __('Add another plan first. This is your only rate plan.');
        }

        if ($this->eligibleParents($plan)->isEmpty()) {
            $names = RoomType::query()
                ->where('property_id', $plan->property_id)
                ->whereIn('id', $plan->roomTypes()->pluck('room_types.id'))
                ->active()
                ->ordered()
                ->pluck('name')
                ->all();

            return $names === []
                ? (string) __('No other plan sells at a nightly price like this one.')
                : (string) __('No other plan sells :names at a nightly price.', ['names' => Arr::join($names, ', ', __(' and '))]);
        }

        return null;
    }

    /**
     * @return EloquentCollection<int, RatePlan>
     */
    public function followers(RatePlan $parent): EloquentCollection
    {
        return $parent->derivedPlans()->active()->ordered()->get();
    }

    public function followersMessage(RatePlan $parent): ?string
    {
        $names = $this->followers($parent)->pluck('name')->all();

        if ($names === []) {
            return null;
        }

        return trans_choice(
            '{1} :names follows this plan.|[2,*] :names follow this plan.',
            count($names),
            ['names' => Arr::join($names, ', ', __(' and '))],
        );
    }

    /**
     * @param  list<int>  $removedRoomTypeIds
     */
    public function unlinkMessage(RatePlan $parent, array $removedRoomTypeIds): ?string
    {
        if ($removedRoomTypeIds === []) {
            return null;
        }

        $parts = [];

        foreach ($this->followers($parent)->load('roomTypes') as $follower) {
            $names = $follower->roomTypes
                ->whereNull('archived_at')
                ->filter(static fn (RoomType $roomType): bool => in_array($roomType->id, $removedRoomTypeIds, true))
                ->pluck('name')
                ->all();

            if ($names !== []) {
                $parts[] = (string) __(':plan follows this plan for :names.', [
                    'plan' => $follower->name,
                    'names' => Arr::join($names, ', ', __(' and ')),
                ]);
            }
        }

        return $parts === [] ? null : implode(' ', $parts);
    }
}
