<?php

declare(strict_types=1);

namespace App\Actions\Rooms;

use App\Models\Rooms\RoomBlock;

/**
 * Names the unit of a block in bulk refusal messages.
 */
final class RoomBlockBulkMessage
{
    public static function for(RoomBlock $block): string
    {
        return $block->bed_id === null
            ? __('Room :number', ['number' => $block->room->number])
            : __('Room :number, bed :label', ['number' => $block->room->number, 'label' => $block->bed?->label]);
    }
}
