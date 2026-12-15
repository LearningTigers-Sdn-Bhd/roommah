<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Models\Property\PropertyAgeGroup;

final class GuestAges
{
    /**
     * @param  list<int>  $childAgeGroupIds
     */
    public static function hasOlderChild(int $propertyId, array $childAgeGroupIds): bool
    {
        if ($childAgeGroupIds === []) {
            return false;
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $propertyId)->orderBy('min_age')->pluck('id')->all();
        $infantBand = count($groups) > 1 ? (int) $groups[0] : null;

        return array_any($childAgeGroupIds, static fn (int $groupId): bool => $groupId !== $infantBand);
    }

    /**
     * Maps each child age to the property's age group. Ages past the last group count as adults.
     *
     * @param  list<int>  $childAges
     * @return array{0: int, 1: list<int>}
     */
    public static function mapAges(int $propertyId, int $adults, array $childAges): array
    {
        $groupIds = [];

        if ($childAges === []) {
            return [$adults, $groupIds];
        }

        $groups = PropertyAgeGroup::query()->where('property_id', $propertyId)->orderBy('min_age')->get();

        foreach ($childAges as $age) {
            $group = $groups->first(static fn (PropertyAgeGroup $group): bool => $age >= $group->min_age && $age <= $group->max_age);

            if ($group === null) {
                $adults++;
            } else {
                $groupIds[] = $group->id;
            }
        }

        return [$adults, $groupIds];
    }
}
