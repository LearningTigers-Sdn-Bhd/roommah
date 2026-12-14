<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Rooms\SellUnit;
use App\Models\Property\Property;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use Carbon\CarbonImmutable;

/**
 * The rooms and beds on sale on each date: the active units of every room type that no open block takes off the night,
 * as the night audit counts rooms available. Above zero: a negative supply is clamped.
 */
final class RoomSupply
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * @return array<string, int> Keyed by `Y-m-d`, both dates included
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return array_map(static fn (array $supply): int => $supply['rooms'] + $supply['beds'], $this->bySellUnit($property, $from, $to));
    }

    /**
     * @return array<string, array{rooms: int, beds: int}>
     */
    public function bySellUnit(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $roomTypes = RoomType::query()->where('property_id', $property->id)->get()->keyBy('id');
        $supply = [];

        foreach ($this->availability->nightsForRoomTypes($roomTypes, $from, $to->addDay()) as $roomTypeId => $nights) {
            $unit = $roomTypes[$roomTypeId]->sell_unit === SellUnit::Bed ? 'beds' : 'rooms';

            foreach ($nights as $night) {
                $date = $night->date->toDateString();
                $supply[$date] ??= ['rooms' => 0, 'beds' => 0];
                $supply[$date][$unit] += max(0, $night->total - $night->blocked);
            }
        }

        return $supply;
    }
}
