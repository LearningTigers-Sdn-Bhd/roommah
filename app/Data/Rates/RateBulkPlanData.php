<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\PricingBasis;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateBulkPlanData extends Data
{
    /**
     * @param  list<RateBulkRoomTypeData>  $roomTypes
     */
    public function __construct(
        public int $id,
        public string $name,
        public PricingBasis $pricingBasis,
        public bool $derived,
        public ?string $followsName,
        public bool $hasOwnPrices,
        public ?int $dayUseMinHours,
        public ?int $dayUseMaxHours,
        public array $roomTypes,
    ) {}

    public static function fromModel(RatePlan $ratePlan): self
    {
        $derived = $ratePlan->parent_rate_plan_id !== null;

        return new self(
            id: $ratePlan->id,
            name: $ratePlan->name,
            pricingBasis: $ratePlan->pricing_basis,
            derived: $derived,
            followsName: $ratePlan->parent?->name,
            hasOwnPrices: ! $derived && $ratePlan->pricing_basis !== PricingBasis::Package,
            dayUseMinHours: $ratePlan->day_use_min_hours,
            dayUseMaxHours: $ratePlan->day_use_max_hours,
            roomTypes: array_values($ratePlan->roomTypes
                ->whereNull('archived_at')
                ->sortBy(['position', 'id'])
                ->map(static fn (RoomType $roomType): RateBulkRoomTypeData => RateBulkRoomTypeData::fromModel($roomType))
                ->all()),
        );
    }
}
