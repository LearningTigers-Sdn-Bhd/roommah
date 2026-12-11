<?php

declare(strict_types=1);

namespace App\Data\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Rooms\RoomType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RoomTypeData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public ?string $print_label,
        public ?string $description,
        public SellUnit $sell_unit,
        public int $max_adults,
        public int $max_children,
        public int $base_occupancy,
        public bool $smoking_allowed,
        public bool $pets_allowed,
        public int $position,
        public bool $archived,
    ) {}

    public static function fromRoomType(RoomType $roomType): self
    {
        return new self(
            id: $roomType->id,
            name: $roomType->name,
            print_label: $roomType->print_label,
            description: $roomType->description,
            sell_unit: $roomType->sell_unit,
            max_adults: $roomType->max_adults,
            max_children: $roomType->max_children,
            base_occupancy: $roomType->base_occupancy,
            smoking_allowed: $roomType->smoking_allowed,
            pets_allowed: $roomType->pets_allowed,
            position: $roomType->position,
            archived: $roomType->archived_at !== null,
        );
    }
}
