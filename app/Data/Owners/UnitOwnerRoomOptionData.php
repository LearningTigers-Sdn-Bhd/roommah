<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Models\Rooms\Room;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitOwnerRoomOptionData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $roomTypeName,
        public ?string $availableFrom = null,
    ) {}

    /** `$availableFrom` is the first night a new ownership can start. Lists that do not assign owners leave it out. */
    public static function fromRoom(Room $room, ?CarbonImmutable $availableFrom = null): self
    {
        return new self($room->id, $room->number, $room->roomType->name, $availableFrom?->toDateString());
    }
}
