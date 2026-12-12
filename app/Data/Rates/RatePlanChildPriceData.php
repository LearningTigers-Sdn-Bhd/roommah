<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Models\Rates\RatePlanChildPrice;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanChildPriceData extends Data
{
    public function __construct(
        public int $ageGroupId,
        public string $label,
        public int $minAge,
        public int $maxAge,
        public AgeBandPricing $pricing,
        public ?string $value,
    ) {}

    public static function fromModel(RatePlanChildPrice $childPrice): self
    {
        return new self(
            ageGroupId: $childPrice->property_age_group_id,
            label: $childPrice->ageGroup->label,
            minAge: $childPrice->ageGroup->min_age,
            maxAge: $childPrice->ageGroup->max_age,
            pricing: $childPrice->pricing,
            value: $childPrice->value,
        );
    }
}
