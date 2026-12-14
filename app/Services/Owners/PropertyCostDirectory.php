<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Rooms\SellUnit;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use Carbon\CarbonImmutable;

/**
 * Reads the staff list of property costs: every cost, or the costs that apply to one month.
 */
final class PropertyCostDirectory
{
    /**
     * The month asked for in the URL, or null for every cost. A value that is not a month answers 404.
     */
    public function month(mixed $value): ?CarbonImmutable
    {
        if ($value === null) {
            return null;
        }

        abort_unless(is_string($value) && preg_match('/\A20[0-9]{2}-(0[1-9]|1[0-2])\z/', $value) === 1, 404);

        return CarbonImmutable::createFromFormat('!Y-m', $value);
    }

    /**
     * Newest first. Archived costs are listed only when no month is chosen, because they apply to no month.
     *
     * @return list<PropertyCost>
     */
    public function costs(Property $property, ?CarbonImmutable $month): array
    {
        $costs = PropertyCost::query()
            ->where('property_id', $property->id)
            ->when($month instanceof CarbonImmutable, fn ($query) => $query->appliesToMonth($month))
            ->with(['rooms' => fn ($rooms) => $rooms->where('rooms.property_id', $property->id)->ordered()])
            ->orderByDesc('starts_on')->orderBy('name')->orderBy('id')
            ->get();

        return array_values($costs->all());
    }

    /**
     * Active rooms that sell as a whole room, for the "chosen units" picker.
     *
     * @return list<Room>
     */
    public function rooms(Property $property): array
    {
        $rooms = $property->rooms()
            ->active()
            ->whereHas('roomType', fn ($types) => $types->where('sell_unit', SellUnit::Room->value))
            ->with('roomType:id,name')
            ->ordered()
            ->get();

        return array_values($rooms->all());
    }
}
