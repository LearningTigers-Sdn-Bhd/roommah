<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Data\Rooms\RoomBlockData;
use App\Data\Rooms\RoomBlockRoomData;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Rooms\RoomBlockNights;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RoomBlockPageController extends Controller
{
    /**
     * Current, upcoming and past blocks on one page. The lists are bounded and eager-loaded, so
     * the page runs the same number of queries however many blocks it shows.
     */
    public function __invoke(Request $request, Property $property, PropertyBusinessDate $businessDate): Response
    {
        $today = $businessDate->date($property);

        $open = $property->roomBlocks()
            ->currentOrUpcoming($today)
            ->with(['room:id,number', 'bed:id,label'])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        $past = $property->roomBlocks()
            ->past($today)
            ->with(['room:id,number', 'bed:id,label'])
            ->orderByDesc('ends_on')
            ->orderByDesc('id')
            ->limit(50)
            ->get();

        $rooms = $property->rooms()
            ->active()
            ->ordered()
            ->with(['beds' => static fn ($query) => $query->active()->ordered()])
            ->get();

        return Inertia::render('rooms/room-blocks/index', [
            'openBlocks' => $open->map(static fn (RoomBlock $block): RoomBlockData => RoomBlockData::fromBlock($block, $today))->values()->all(),
            'pastBlocks' => $past->map(static fn (RoomBlock $block): RoomBlockData => RoomBlockData::fromBlock($block, $today))->values()->all(),
            'rooms' => $rooms->map(static fn (Room $room): RoomBlockRoomData => RoomBlockRoomData::fromRoom($room))->values()->all(),
            'reasons' => RoomBlockReason::options(),
            'today' => $today->toDateString(),
            'statuses' => array_map(
                static fn (HousekeepingStatus $status): array => ['value' => $status->value, 'label' => $status->label()],
                [HousekeepingStatus::Dirty, HousekeepingStatus::Clean],
            ),
            'maxNights' => RoomBlockNights::MAX_NIGHTS,
        ]);
    }
}
