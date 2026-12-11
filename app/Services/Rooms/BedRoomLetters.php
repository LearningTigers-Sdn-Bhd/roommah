<?php

declare(strict_types=1);

namespace App\Services\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;

/**
 * The default bed prefix of each active dorm room: its letter by its place among the property's
 * active beds-selling rooms in room order, the first is A. Read only.
 */
final class BedRoomLetters
{
    public function __construct(private readonly BedLabelGenerator $labels) {}

    /**
     * @return array<int, string> The letter of each active dorm room, keyed by room id.
     */
    public function forProperty(Property $property): array
    {
        return $property->rooms()
            ->active()
            ->whereHas('roomType', static fn ($query) => $query->where('sell_unit', SellUnit::Bed->value))
            ->ordered()
            ->pluck('id')
            ->values()
            ->mapWithKeys(fn (int $id, int $index): array => [$id => $this->labels->letter($index)])
            ->all();
    }
}
