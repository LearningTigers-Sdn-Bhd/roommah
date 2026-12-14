<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Models\Rooms\Room;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitOwnerRoomOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $roomTypeName,
    ) {}

    public static function fromRoom(Room $room): self
    {
        return new self($room->id, $room->number, $room->roomType->name);
    }
}
