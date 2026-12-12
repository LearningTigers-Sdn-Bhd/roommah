<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rooms\SellUnit;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanRoomTypeChoiceData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public SellUnit $sellUnit,
        public bool $fits,
    ) {}

    public static function forPlan(RoomType $roomType, RatePlan $ratePlan): self
    {
        return new self(
            id: $roomType->id,
            name: $roomType->name,
            sellUnit: $roomType->sell_unit,
            fits: $ratePlan->pricing_basis->fits($roomType->sell_unit),
        );
    }
}
