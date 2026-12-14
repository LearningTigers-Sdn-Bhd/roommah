<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Enums\Rooms\RoomBlockReason;
use App\Events\Rooms\RoomInventoryChanged;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use App\Services\Rooms\RoomBlockConflicts;
use App\Services\Rooms\RoomBlockNights;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class UpdateRoomBlock
{
    public function __construct(
        private readonly RoomBlockConflicts $conflicts,
        private readonly RoomBlockNights $nights,
        private readonly PropertyBusinessDate $businessDate,
    ) {}

    /**
     * Change the reason, nights or notes of an open block. The room and bed never change.
     * Returns false when nothing changed, so the caller does not report a save that did not happen.
     *
     * @param  array<string, mixed>  $attributes  Validated block fields: reason, starts_on, ends_on, notes.
     */
    public function __invoke(Property $property, User $actor, RoomBlock $block, array $attributes): bool
    {
        // The catch block needs these outside the rolled-back transaction, so load them now.
        $block->load(['room', 'bed']);

        try {
            return DB::transaction(fn (): bool => $this->update($property, $actor, $block, $attributes));
        } catch (QueryException $exception) {
            if (RoomBlockConflicts::isOverlap($exception)) {
                throw $this->conflicts->refusal(
                    $block->room,
                    $block->bed,
                    (string) $attributes['starts_on'],
                    (string) $attributes['ends_on'],
                    $block->id,
                );
            }

            throw $exception;
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function update(Property $property, User $actor, RoomBlock $block, array $attributes): bool
    {
        $property = Property::query()->lockForUpdate()->findOrFail($property->id);

        $room = Room::query()
            ->where('property_id', $property->id)
            ->lockForUpdate()
            ->findOrFail($block->room_id);

        $block = RoomBlock::query()
            ->where('property_id', $property->id)
            ->with('bed')
            ->lockForUpdate()
            ->find($block->id);

        if ($block === null) {
            throw ActionRefused::because(
                __('This block was removed. Refresh the block list and choose another block.'),
                'room_block_removed',
            );
        }

        $today = $this->businessDate->date($property);

        $this->checkState($block, $today);

        $start = $this->nights->parse($attributes['starts_on'] ?? null);
        $end = $this->nights->parse($attributes['ends_on'] ?? null);
        $this->nights->checkUpdate($start, $end, $block->starts_on, $today);

        $clash = $this->conflicts->first($room, $block->bed_id, $start->toDateString(), $end->toDateString(), $block->id);

        if ($clash !== null) {
            throw ActionRefused::because($this->conflicts->message($room, $block->bed, $clash), 'room_block_overlap');
        }

        $oldStart = $block->starts_on->toDateString();
        $oldEnd = $block->ends_on->toDateString();

        $block->fill([
            'reason' => $this->reason($attributes['reason'] ?? null),
            'starts_on' => $start->toDateString(),
            'ends_on' => $end->toDateString(),
            'notes' => $attributes['notes'] ?? null,
        ]);

        $changes = array_keys($block->getDirty());

        if ($changes === []) {
            return false;
        }

        $block->save();

        if ($oldStart !== $start->toDateString() || $oldEnd !== $end->toDateString()) {
            event(new RoomInventoryChanged($property->id, $oldStart, $oldEnd, $room->room_type_id));
            event(new RoomInventoryChanged($property->id, $start->toDateString(), $end->toDateString(), $room->room_type_id));
        }

        activity()
            ->performedOn($block)
            ->causedBy($actor)
            ->event('room_block.updated')
            ->withProperties([
                'property_id' => $property->id,
                'room_id' => $block->room_id,
                'bed_id' => $block->bed_id,
                'changes' => $changes,
            ])
            ->tap(static fn ($activity) => $activity->property_id = $property->id)
            ->log('Room block updated');

        return true;
    }

    private function checkState(RoomBlock $block, CarbonImmutable $today): void
    {
        if ($block->completed_at !== null) {
            throw ActionRefused::because(
                __('This block has ended. Create a new block for other nights.'),
                'room_block_ended',
            );
        }

        if ($block->ends_on->lessThan($today)) {
            throw ActionRefused::because(
                __('This block is over. Create a new block for other nights.'),
                'room_block_past',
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
