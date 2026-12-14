<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\HousekeepingStatus;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;

final class EndRoomBlock
{
    public function __construct(
        private readonly PropertyBusinessDate $businessDate,
        private readonly UpdateRoomStatus $updateRoomStatus,
    ) {}

    /**
     * Return a block that is running today to sale. The row and its dates stay for history.
     * A whole-room block asks whether the room is Dirty or Clean, and that becomes its status.
     * Ending may set either one, whatever the status was.
     */
    public function __invoke(Property $property, User $actor, RoomBlock $block, ?HousekeepingStatus $status): void
    {
        DB::transaction(function () use ($property, $actor, $block, $status): void {
            $property = Property::query()->lockForUpdate()->findOrFail($property->id);

            $room = Room::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->findOrFail($block->room_id);

            $block = RoomBlock::query()
                ->where('property_id', $property->id)
                ->lockForUpdate()
                ->find($block->id);

            if ($block === null) {
                throw ActionRefused::because(
                    __('This block was removed. Refresh the block list and choose another block.'),
                    'room_block_removed',
                );
            }

            $today = $this->businessDate->date($property);

            if ($block->completed_at !== null) {
                throw ActionRefused::because(
                    __('This block has already ended. Refresh the block list.'),
                    'room_block_ended',
                );
            }

            if ($block->starts_on->greaterThan($today)) {
                throw ActionRefused::because(
                    __('This block has not started. Cancel it instead.'),
                    'room_block_not_started',
                );
            }

            if ($block->ends_on->lessThan($today)) {
                throw ActionRefused::because(
                    __('This block is already over. Choose a block in progress.'),
                    'room_block_past',
                );
            }

            if ($block->bed_id === null && ! in_array($status, [HousekeepingStatus::Dirty, HousekeepingStatus::Clean], true)) {
                throw ActionRefused::because(
                    __('Choose whether the room is Dirty or Clean before ending its block.'),
                    'room_block_status_required',
                );
            }

            $block->forceFill(['completed_at' => now()])->save();

            if ($block->bed_id === null && $status instanceof HousekeepingStatus) {
                ($this->updateRoomStatus)($actor, $room, $status);
            }

            activity()
                ->performedOn($block)
                ->causedBy($actor)
                ->event('room_block.ended')
                ->withProperties([
                    'property_id' => $property->id,
                    'room_id' => $block->room_id,
                    'bed_id' => $block->bed_id,
                    'room_status' => $block->bed_id === null ? $status?->value : null,
                ])
                ->tap(static fn ($activity) => $activity->property_id = $property->id)
                ->log('Room block ended');

            $firstNight = $block->starts_on->gt($today) ? $block->starts_on->toDateString() : $today->toDateString();
            event(new RoomInventoryChanged($property->id, $firstNight, $block->ends_on->toDateString(), $room->room_type_id));
        });
    }
}
