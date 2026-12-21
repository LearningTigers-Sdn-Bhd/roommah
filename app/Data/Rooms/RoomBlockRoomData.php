<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Models\Rooms\Bed;
use App\Models\Rooms\Room;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * An active room with its active beds, for the block form.
 */
#[TypeScript]
final class RoomBlockRoomData extends Data
{
    /**
     * @param  list<RoomBlockBedData>  $beds
     */
    public function __construct(
        public int $id,
        public string $number,
        public string $room_type_name,
        public ?int $room_group_id,
        public array $beds,
    ) {}

    public static function fromRoom(Room $room): self
    {
        return new self(
            id: $room->id,
            number: $room->number,
            room_type_name: $room->roomType->name,
            room_group_id: $room->room_group_id,
            beds: array_values($room->beds
                ->map(static fn (Bed $bed): RoomBlockBedData => RoomBlockBedData::fromBed($bed))
                ->all()),
        );
    }
}
