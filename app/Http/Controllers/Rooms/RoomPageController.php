<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Data\Rooms\BedData;
use App\Data\Rooms\RoomData;
use App\Data\Rooms\RoomGroupData;
use App\Data\Rooms\RoomTypeData;
use App\Enums\Rooms\SellUnit;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomGroup;
use App\Models\Rooms\RoomType;
use App\Services\Rooms\BedLabelGenerator;
use App\Services\Rooms\BedRoomLetters;
use App\Services\Rooms\RoomNumberGenerator;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RoomPageController extends Controller
{
    /**
     * The property's rooms, groups and room types on one page. The lists are bounded, so they
     * load in a fixed number of queries and the browser groups and filters them.
     */
    public function __invoke(Request $request, Property $property, BedRoomLetters $bedRoomLetters): Response
    {
        return Inertia::render('rooms/rooms/index', [
            'rooms' => $property->rooms()
                ->orderByRaw('archived_at IS NOT NULL')
                ->ordered()
                ->get()
                ->map(static fn (Room $room): RoomData => RoomData::fromRoom($room))
                ->values()
                ->all(),
            'groups' => $property->roomGroups()
                ->ordered()
                ->get()
                ->map(static fn (RoomGroup $group): RoomGroupData => RoomGroupData::fromRoomGroup($group))
                ->values()
                ->all(),
            'roomTypes' => $property->roomTypes()
                ->ordered()
                ->get()
                ->map(static fn (RoomType $roomType): RoomTypeData => RoomTypeData::fromRoomType($roomType))
                ->values()
                ->all(),
            'beds' => Bed::query()
                ->whereHas('room', static fn ($query) => $query->where('property_id', $property->id))
                ->ordered()
                ->get()
                ->map(static fn (Bed $bed): BedData => BedData::fromBed($bed))
                ->values()
                ->all(),
            'bedPrefixes' => $bedRoomLetters->forProperty($property),
            'generateLimit' => RoomNumberGenerator::MAX_ROOMS,
            'bedLimit' => BedLabelGenerator::MAX_BEDS,
            'canManage' => $request->user()?->can('rooms.manage') ?? false,
            'bedsOn' => in_array(SellUnit::Bed, SellUnit::availableFor($property), true),
        ]);
    }
}
