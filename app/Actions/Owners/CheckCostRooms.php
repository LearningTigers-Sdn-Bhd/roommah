<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Rooms\SellUnit;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;

/**
 * Checks the rooms picked for a cost before it is saved: at least one, no repeats, all active rooms of this property
 * that sell as a whole room.
 */
final class CheckCostRooms
{
    /**
     * @param  list<int>  $roomIds
     * @return list<int> The room IDs, sorted.
     */
    public function forChosen(Property $property, array $roomIds): array
    {
        $roomIds = array_values(array_unique($roomIds));
        sort($roomIds);

        if ($roomIds === []) {
            throw ActionRefused::because(__('Choose at least one unit.'), 'cost_rooms_missing');
        }

        $eligible = Room::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereKey($roomIds)
            ->whereHas('roomType', fn ($types) => $types->where('sell_unit', SellUnit::Room->value))
            ->count();

        if ($eligible !== count($roomIds)) {
            throw ActionRefused::because(__('Choose active rooms of this property that are sold as whole units.'), 'cost_rooms_ineligible');
        }

        return $roomIds;
    }
}
