<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Models\Rooms\Room;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the rooms list, and the values of its edit form.
 */
#[TypeScript]
final class RoomData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public ?string $print_label,
        public int $room_type_id,
        public ?int $room_group_id,
        public bool $archived,
    ) {}

    public static function fromRoom(Room $room): self
    {
        return new self(
            id: $room->id,
            number: $room->number,
            print_label: $room->print_label,
            room_type_id: $room->room_type_id,
            room_group_id: $room->room_group_id,
            archived: $room->archived_at !== null,
        );
    }
}
