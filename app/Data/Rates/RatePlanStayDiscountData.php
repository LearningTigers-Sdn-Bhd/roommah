<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\StayDiscountType;
use App\Models\Rates\RatePlanStayDiscount;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanStayDiscountData extends Data
{
    public function __construct(
        public int $id,
        public int $minNights,
        public StayDiscountType $discountType,
        public string $value,
        public bool $perRoom,
        public int $fromNight,
    ) {}

    public static function fromModel(RatePlanStayDiscount $discount): self
    {
        return new self(
            id: $discount->id,
            minNights: $discount->min_nights,
            discountType: $discount->discount_type,
            value: $discount->value,
            perRoom: $discount->per_room,
            fromNight: $discount->from_night,
        );
    }
}
