<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;

final class CancelRoomBlock
{
    public function __construct(private readonly PropertyBusinessDate $businessDate) {}

    /**
     * Delete a block that has not started. The activity log keeps its details.
     */
    public function __invoke(Property $property, User $actor, RoomBlock $block): void
    {
        DB::transaction(function () use ($property, $actor, $block): void {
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
                    __('This block has already ended. Choose an upcoming block.'),
                    'room_block_ended',
                );
            }

            if ($block->ends_on->lessThan($today)) {
                throw ActionRefused::because(
                    __('This block is already over. Choose an upcoming block.'),
                    'room_block_past',
                );
            }

            if ($block->starts_on->lessThanOrEqualTo($today)) {
                throw ActionRefused::because(
                    __('This block has started. End it instead of cancelling it.'),
                    'room_block_started',
                );
            }

            activity()
                ->performedOn($block)
                ->causedBy($actor)
                ->event('room_block.cancelled')
                ->withProperties([
                    'property_id' => $property->id,
                    'room_id' => $block->room_id,
                    'bed_id' => $block->bed_id,
                    'reason' => $block->reason->value,
                    'starts_on' => $block->starts_on->toDateString(),
                    'ends_on' => $block->ends_on->toDateString(),
                    'notes' => $block->notes,
                ])
                ->tap(static fn ($activity) => $activity->property_id = $property->id)
                ->log('Room block cancelled');

            $firstNight = $block->starts_on->toDateString();
            $lastNight = $block->ends_on->toDateString();
            $block->delete();

            event(new RoomInventoryChanged($property->id, $firstNight, $lastNight, $room->room_type_id));
        });
    }
}
