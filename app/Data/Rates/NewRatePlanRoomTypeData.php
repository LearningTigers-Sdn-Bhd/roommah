<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\PricingBasis;
use App\Enums\Rooms\SellUnit;
use App\Models\Rooms\RoomType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class NewRatePlanRoomTypeData extends Data
{
    /**
     * @param  list<string>  $fitsBases
     */
    public function __construct(
        public int $id,
        public string $name,
        public SellUnit $sellUnit,
        public array $fitsBases,
    ) {}

    public static function fromModel(RoomType $roomType): self
    {
        $fits = array_values(array_map(
            static fn (PricingBasis $basis): string => $basis->value,
            array_filter(PricingBasis::cases(), static fn (PricingBasis $basis): bool => $basis->fits($roomType->sell_unit)),
        ));

        return new self(
            id: $roomType->id,
            name: $roomType->name,
            sellUnit: $roomType->sell_unit,
            fitsBases: $fits,
        );
    }
}
