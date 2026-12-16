<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\PricingBasis;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanSwitchData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public PricingBasis $pricingBasis,
        public bool $usesChildPrices,
    ) {}

    /**
     * @return list<self>
     */
    public static function forProperty(Property $property): array
    {
        return array_values($property->ratePlans()
            ->active()
            ->ordered()
            ->get(['id', 'name', 'pricing_basis', 'package_unit'])
            ->map(static fn (RatePlan $plan): self => new self(
                id: $plan->id,
                name: $plan->name,
                pricingBasis: $plan->pricing_basis,
                usesChildPrices: ($plan->pricing_basis->usesChildPrices() || $plan->package_unit === PackageUnit::PerGuest),
            ))
            ->all());
    }
}
