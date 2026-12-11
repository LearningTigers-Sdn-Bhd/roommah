<?php

declare(strict_types=1);

namespace App\Data\Catalogues;

use App\Models\Catalogues\ChargeItemChildPrice;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChargeItemChildPriceData extends Data
{
    public function __construct(
        public int $property_age_group_id,
        public string $age_group_label,
        public string $pricing,
        public ?string $value,
    ) {}

    public static function fromPrice(ChargeItemChildPrice $price): self
    {
        return new self(
            property_age_group_id: $price->property_age_group_id,
            age_group_label: $price->ageGroup->label,
            pricing: $price->pricing->value,
            value: $price->value,
        );
    }
}
