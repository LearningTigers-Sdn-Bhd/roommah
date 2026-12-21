<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Models\Rates\RatePlan;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateCalendarPlanData extends Data
{
    /**
     * @param  list<RateCalendarCellData>  $cells
     */
    public function __construct(
        public int $id,
        public string $name,
        public PricingBasis $pricingBasis,
        public bool $derived,
        public ?int $followsId,
        public ?string $followsName,
        public ?RateDerivation $derivation,
        public ?string $derivationValue,
        public array $cells,
        public ?int $fixedNights,
        public ?string $packageUnit,
        /** @var list<int> */
        public array $arrivalDays,
    ) {}

    /**
     * @param  list<RateCalendarCellData>  $cells
     */
    public static function fromModel(RatePlan $ratePlan, array $cells): self
    {
        return new self(
            id: $ratePlan->id,
            name: $ratePlan->name,
            pricingBasis: $ratePlan->pricing_basis,
            derived: $ratePlan->parent_rate_plan_id !== null,
            followsId: $ratePlan->parent_rate_plan_id,
            followsName: $ratePlan->parent?->name,
            derivation: $ratePlan->derivation,
            derivationValue: $ratePlan->derivation_value,
            cells: $cells,
            fixedNights: $ratePlan->fixed_nights,
            packageUnit: $ratePlan->package_unit?->value,
            arrivalDays: array_values($ratePlan->arrivalWeekdays->map(static fn ($day): int => $day->weekday->isoNumber())->all()),
        );
    }
}
