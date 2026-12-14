<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\RoomBlockReason;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Rooms\RoomBlockConflicts;
use App\Services\Rooms\RoomBlockNights;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class CreateRoomBlock
{
    public function __construct(
        private readonly RoomBlockConflicts $conflicts,
        private readonly RoomBlockNights $nights,
        private readonly PropertyBusinessDate $businessDate,
    ) {}

    /**
     * Take an active room, or one of its active beds, out of sale for the chosen nights.
     *
     * @param  array<string, mixed>  $attributes  Validated block fields: reason, starts_on, ends_on, notes.
     */
    public function __invoke(Property $property, User $actor, Room $room, ?Bed $bed, array $attributes): RoomBlock
    {
        try {
            return DB::transaction(fn (): RoomBlock => $this->create($property, $actor, $room, $bed, $attributes));
        } catch (QueryException $exception) {
            if (RoomBlockConflicts::isOverlap($exception)) {
                throw $this->conflicts->refusal($room, $bed, (string) $attributes['starts_on'], (string) $attributes['ends_on']);
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function create(Property $property, User $actor, Room $room, ?Bed $bed, array $attributes): RoomBlock
    {
        $property = Property::query()->lockForUpdate()->findOrFail($property->id);

        $room = Room::query()
            ->where('property_id', $property->id)
            ->lockForUpdate()
            ->findOrFail($room->id);

        $bed = $bed !== null
            ? Bed::query()->where('room_id', $room->id)->lockForUpdate()->findOrFail($bed->id)
            : null;

        $this->checkAvailable($room, $bed);

        $today = $this->businessDate->date($property);
        $start = $this->nights->parse($attributes['starts_on'] ?? null);
        $end = $this->nights->parse($attributes['ends_on'] ?? null);
        $this->nights->checkNew($start, $end, $today);

        $clash = $this->conflicts->first($room, $bed?->id, $start->toDateString(), $end->toDateString());

        if ($clash !== null) {
            throw ActionRefused::because($this->conflicts->message($room, $bed, $clash), 'room_block_overlap');
        }

        $reason = $this->reason($attributes['reason'] ?? null);

        $block = new RoomBlock([
            'reason' => $reason,
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'notes' => $attributes['notes'] ?? null,
        ]);
        $block->property_id = $property->id;
        $block->room_id = $room->id;
        $block->bed_id = $bed?->id;
        $block->created_by = $actor->id;
        $block->save();

        activity()
            ->performedOn($block)
            ->causedBy($actor)
            ->event('room_block.created')
            ->withProperties([
                'property_id' => $property->id,
                'room_id' => $room->id,
                'bed_id' => $bed?->id,
                'reason' => $reason->value,
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
                'notes' => $block->notes,
            ])
            ->tap(static fn ($activity) => $activity->property_id = $property->id)
            ->log('Room block created');

        event(new RoomInventoryChanged($property->id, $start->toDateString(), $end->toDateString(), $room->room_type_id));

        return $block;
    }

    private function checkAvailable(Room $room, ?Bed $bed): void
    {
        if ($room->archived_at !== null) {
            throw ActionRefused::because(
                __('Room :number is archived. Restore it before blocking it.', ['number' => $room->number]),
                'room_archived',
            );
        }

        if ($bed !== null && $bed->archived_at !== null) {
            throw ActionRefused::because(
                __('Bed :label is archived. Restore it before blocking it.', ['label' => $bed->label]),
                'bed_archived',
            );
        }
    }

    private function reason(mixed $value): RoomBlockReason
    {
        $reason = $value instanceof RoomBlockReason ? $value : RoomBlockReason::tryFrom((string) $value);

        if (! $reason instanceof RoomBlockReason) {
            throw ActionRefused::because(__('Choose a reason for the block.'), 'room_block_reason_invalid');
        }

        return $reason;
    }
}
