<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Models\Rooms\RoomType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePricingRoomTypeData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public int $maxAdults,
        public int $baseOccupancy,
        public ?string $pricedUntil,
        public bool $ending,
    ) {}

    public static function fromModel(RoomType $roomType, ?string $pricedUntil, bool $ending): self
    {
        return new self(
            id: $roomType->id,
            name: $roomType->name,
            maxAdults: $roomType->max_adults,
            baseOccupancy: $roomType->base_occupancy,
            pricedUntil: $pricedUntil,
            ending: $ending,
        );
    }
}
