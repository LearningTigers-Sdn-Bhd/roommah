<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Data\Owners\UnitOwnerRoomOptionData;
use App\Data\Owners\UnitOwnerRowData;
use App\Enums\Rooms\SellUnit;
use App\Models\Owners\UnitOwner;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use Carbon\CarbonImmutable;

/**
 * Reads the staff directory of one property: active owners with their ownerships, and the rooms that can still be
 * given to an owner. Eight queries however many owners the property has.
 */
final class UnitOwnerDirectory
{
    /**
     * @return list<UnitOwnerRowData>
     */
    public function owners(Property $property): array
    {
        $owners = UnitOwner::query()
            ->where('property_id', $property->id)
            ->active()
            ->with([
                'openLink',
                'bankAccount',
                'contracts' => fn ($query) => $query->orderByDesc('starts_on')->orderByDesc('id'),
                'contracts.room.roomType',
            ])
            ->orderByRaw('lower(name)')
            ->get();

        return array_values($owners
            ->map(static fn (UnitOwner $owner): UnitOwnerRowData => UnitOwnerRowData::fromOwner($owner))
            ->all());
    }

    /**
     * Active rooms that sell as a whole room and have no open-ended ownership. A room whose ownership has a last night
     * is offered from the day after it, so the next owner or share can be entered ahead.
     *
     * @return list<UnitOwnerRoomOptionData>
     */
    public function availableRooms(Property $property, CarbonImmutable $today): array
    {
        $rooms = $property->rooms()
            ->active()
            ->whereHas('roomType', fn ($types) => $types->where('sell_unit', SellUnit::Room->value))
            ->whereDoesntHave('ownerContracts', fn ($contracts) => $contracts->whereNull('ends_on'))
            ->withMax('ownerContracts as last_owned_night', 'ends_on')
            ->with('roomType:id,name')
            ->ordered()
            ->get();

        return array_values($rooms
            ->map(fn (Room $room): UnitOwnerRoomOptionData => UnitOwnerRoomOptionData::fromRoom($room, $this->availableFrom($room, $today)))
            ->all());
    }

    /** The day after the room's last owned night, or today when that has passed. */
    private function availableFrom(Room $room, CarbonImmutable $today): CarbonImmutable
    {
        $lastNight = $room->getAttribute('last_owned_night');

        return is_string($lastNight) ? CarbonImmutable::parse($lastNight)->addDay()->max($today) : $today;
    }
}
