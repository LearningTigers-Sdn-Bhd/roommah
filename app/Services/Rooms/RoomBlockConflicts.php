<?php

declare(strict_types=1);

namespace App\Services\Rooms;

use App\Exceptions\ActionRefused;
use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomBlock;
use Illuminate\Database\QueryException;

/**
 * Finds open blocks that clash with planned nights. Read only.
 *
 * A whole-room block clashes with any open block in the room. A bed block clashes with a
 * whole-room block and with a block on the same bed. Two different beds never clash.
 */
final class RoomBlockConflicts
{
    /**
     * The earliest open block that clashes with the planned nights, or null.
     */
    public function first(Room $room, ?int $bedId, string $startsOn, string $endsOn, ?int $ignoreBlockId = null): ?RoomBlock
    {
        return RoomBlock::query()
            ->where('room_id', $room->id)
            ->open()
            ->overlapping($startsOn, $endsOn)
            ->when($ignoreBlockId !== null, static fn ($query) => $query->whereKeyNot($ignoreBlockId))
            ->when(
                $bedId !== null,
                static fn ($query) => $query->where(
                    static fn ($query) => $query->whereNull('bed_id')->orWhere('bed_id', $bedId),
                ),
            )
            ->orderBy('starts_on')
            ->orderBy('id')
            ->first();
    }

    /**
     * The message names the clashing block, so staff know to edit that one instead of adding
     * a second block over the same nights.
     */
    public function message(Room $room, ?Bed $bed, RoomBlock $clash): string
    {
        $unit = $bed !== null
            ? __('Room :number, bed :label', ['number' => $room->number, 'label' => $bed->label])
            : __('Room :number', ['number' => $room->number]);

        return __(':unit is already blocked from :from to :to. Edit that block instead.', [
            'unit' => $unit,
            'from' => $clash->starts_on->format('j M Y'),
            'to' => $clash->ends_on->format('j M Y'),
        ]);
    }

    /**
     * The refusal for a clash found by the query, or a general one while a racing insert is the
     * only reason the database refused.
     */
    public function refusal(Room $room, ?Bed $bed, string $startsOn, string $endsOn, ?int $ignoreBlockId = null): ActionRefused
    {
        $clash = $this->first($room, $bed?->id, $startsOn, $endsOn, $ignoreBlockId);

        return ActionRefused::because(
            $clash !== null
                ? $this->message($room, $bed, $clash)
                : __('Another block already covers these nights. Reload the page and pick other nights.'),
            'room_block_overlap',
        );
    }

    /**
     * PostgreSQL exclusion constraint violation.
     */
    public static function isOverlap(QueryException $exception): bool
    {
        return ($exception->errorInfo[0] ?? null) === '23P01';
    }
}
