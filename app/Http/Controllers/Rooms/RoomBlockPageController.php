<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Data\Rooms\RoomBlockData;
use App\Data\Rooms\RoomBlockRoomData;
use App\Data\Rooms\RoomGroupData;
use App\Enums\Rooms\HousekeepingStatus;
use App\Enums\Rooms\RoomBlockReason;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\BulkRoomBlocksRequest;
use App\Http\Requests\Rooms\RoomBlockHistoryRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\Rooms\RoomGroup;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Rooms\RoomBlockHistory;
use App\Services\Rooms\RoomBlockNights;
use Inertia\Inertia;
use Inertia\Response;

final class RoomBlockPageController extends Controller
{
    /**
     * Current, upcoming and past blocks on one page. The lists are eager-loaded, so
     * the page runs the same number of queries however many blocks it shows.
     */
    public function __invoke(RoomBlockHistoryRequest $request, Property $property, PropertyBusinessDate $businessDate, RoomBlockHistory $history): Response
    {
        $today = $businessDate->date($property);

        $open = $property->roomBlocks()
            ->currentOrUpcoming($today)
            ->with(['room:id,number,room_type_id,room_group_id', 'room.roomType:id,name', 'bed:id,label'])
            ->orderBy('starts_on')
            ->orderBy('id')
            ->get();

        $filters = $request->filters();
        $past = $history->paginate($property, $today, $filters);

        $rooms = $property->rooms()
            ->active()
            ->ordered()
            ->with(['roomType:id,name', 'beds' => static fn ($query) => $query->active()->ordered()])
            ->get();

        return Inertia::render('rooms/room-blocks/index', [
            'openBlocks' => $open->map(static fn (RoomBlock $block): RoomBlockData => RoomBlockData::fromBlock($block, $today))->values()->all(),
            'pastBlocks' => collect($past->items())->map(static fn (RoomBlock $block): RoomBlockData => RoomBlockData::fromBlock($block, $today))->values()->all(),
            'pastPagination' => ['current_page' => $past->currentPage(), 'last_page' => $past->lastPage()],
            'historyFilters' => $filters,
            'maxBulk' => BulkRoomBlocksRequest::MAX_BLOCKS,
            'rooms' => $rooms->map(static fn (Room $room): RoomBlockRoomData => RoomBlockRoomData::fromRoom($room))->values()->all(),
            'roomGroups' => $property->roomGroups()
                ->orderBy('position')
                ->orderBy('id')
                ->get()
                ->map(static fn (RoomGroup $group): RoomGroupData => RoomGroupData::fromRoomGroup($group))
                ->all(),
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
