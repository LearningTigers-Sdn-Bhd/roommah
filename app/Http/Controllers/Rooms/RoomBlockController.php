<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rooms;

use App\Actions\Rooms\CancelRoomBlock;
use App\Actions\Rooms\CreateRoomBlock;
use App\Actions\Rooms\CreateRoomBlocks;
use App\Actions\Rooms\EndRoomBlock;
use App\Actions\Rooms\UpdateRoomBlock;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rooms\EndRoomBlockRequest;
use App\Http\Requests\Rooms\RoomBlockRequest;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class RoomBlockController extends Controller
{
    public function store(
        RoomBlockRequest $request,
        Property $property,
        CreateRoomBlock $createRoomBlock,
        CreateRoomBlocks $createRoomBlocks,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $rooms = $request->rooms();
        $bed = $request->bed();

        if ($rooms->count() === 1) {
            $room = $rooms->firstOrFail();

            $createRoomBlock($property, $actor, $room, $bed, $request->blockAttributes());

            Toast::success($this->blockedMessage($room, $bed));

            return $this->back($property);
        }

        $result = $createRoomBlocks($property, $actor, $rooms, $request->blockAttributes());

        Inertia::flash('toast', $result->toast('blocked'));

        return $this->back($property);
    }

    public function update(RoomBlockRequest $request, Property $property, RoomBlock $roomBlock, UpdateRoomBlock $updateRoomBlock): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $changed = $updateRoomBlock($property, $actor, $roomBlock, $request->blockAttributes());

        if ($changed) {
            Toast::success(__('Block saved.'));
        } else {
            Toast::info(__('Nothing changed.'));
        }

        return $this->back($property);
    }

    public function end(EndRoomBlockRequest $request, Property $property, RoomBlock $roomBlock, EndRoomBlock $endRoomBlock): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $endRoomBlock($property, $actor, $roomBlock, $request->status());

        $roomBlock->load(['room', 'bed']);

        Toast::success($this->releasedMessage($roomBlock));

        return $this->back($property);
    }

    public function cancel(Request $request, Property $property, RoomBlock $roomBlock, CancelRoomBlock $cancelRoomBlock): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();

        $cancelRoomBlock($property, $actor, $roomBlock);

        Toast::success(__('Block cancelled.'));

        return $this->back($property);
    }

    private function blockedMessage(Room $room, ?Bed $bed): string
    {
        return $bed === null
            ? __('Room :number blocked.', ['number' => $room->number])
            : __('Room :number, bed :label blocked.', ['number' => $room->number, 'label' => $bed->label]);
    }

    private function releasedMessage(RoomBlock $block): string
    {
        return $block->bed_id === null
            ? __('Room :number is back in service.', ['number' => $block->room->number])
            : __('Room :number, bed :label is back in service.', ['number' => $block->room->number, 'label' => $block->bed?->label]);
    }

    private function back(Property $property): RedirectResponse
    {
        return back(fallback: route('rooms.room-blocks.index', ['property' => $property->code]));
    }
}
