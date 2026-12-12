<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rooms\RoomType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateBulkRoomTypeData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $maxAdults,
        public int $baseOccupancy,
    ) {}

    public static function fromModel(RoomType $roomType): self
    {
        return new self(
            id: $roomType->id,
            name: $roomType->name,
            maxAdults: $roomType->max_adults,
            baseOccupancy: $roomType->base_occupancy,
        );
    }
}
