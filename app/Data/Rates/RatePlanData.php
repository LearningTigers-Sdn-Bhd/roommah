<?php

declare(strict_types=1);

namespace App\Data\Rates;

use App\Enums\Rates\EarlyDeparturePolicy;
use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Enums\Rates\RatePlanStatus;
use App\Models\Rates\RatePlan;
use Brick\Math\BigDecimal;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/** One row of the rate plans list and the values of the plan editor. */
#[TypeScript]
final class RatePlanData extends Data
{
    /**
     * @param  list<int>  $roomTypeIds
     * @param  list<string>  $roomTypeNames
     * @param  list<string>  $arrivalWeekdays
     */
    public function __construct(
        public int $id,
        public string $name,
        public ?string $description,
        public PricingBasis $pricingBasis,
        public EarlyDeparturePolicy $earlyDeparturePolicy,
        public ?int $dayUseMinHours,
        public ?int $dayUseMaxHours,
        public ?string $dayUseFrom,
        public ?string $dayUseUntil,
        public ?int $minRooms,
        public ?int $maxRooms,
        public ?int $groupRatePlanId,
        public bool $usesChildPrices,
        public string $family,
        public string $pricingLabel,
        public string $extraAdultAmount,
        public string $extraChildAmount,
        public string $singleSupplement,
        public bool $archived,
        public RatePlanStatus $status,
        public bool $isDerived,
        public bool $checkChildPrices,
        public bool $isComplimentary,
        public array $roomTypeIds,
        public array $roomTypeNames,
        public array $arrivalWeekdays,
    ) {}

    public static function fromModel(RatePlan $ratePlan): self
    {
        $roomTypes = $ratePlan->roomTypes
            ->whereNull('archived_at')
            ->sortBy(['position', 'id'])
            ->values();

        /** @var list<string> $arrivalWeekdays */
        $arrivalWeekdays = $ratePlan->relationLoaded('arrivalWeekdays')
            ? array_values($ratePlan->arrivalWeekdays
                ->sortBy(static fn ($row): int => $row->weekday->isoNumber())
                ->map(static fn ($row): string => $row->weekday->value)
                ->all())
            : [];

        return new self(
            id: $ratePlan->id,
            name: $ratePlan->name,
            description: $ratePlan->description,
            pricingBasis: $ratePlan->pricing_basis,
            earlyDeparturePolicy: $ratePlan->early_departure_policy,
            dayUseMinHours: $ratePlan->day_use_min_hours,
            dayUseMaxHours: $ratePlan->day_use_max_hours,
            dayUseFrom: $ratePlan->day_use_from === null ? null : substr($ratePlan->day_use_from, 0, 5),
            dayUseUntil: $ratePlan->day_use_until === null ? null : substr($ratePlan->day_use_until, 0, 5),
            minRooms: $ratePlan->min_rooms,
            maxRooms: $ratePlan->max_rooms,
            groupRatePlanId: $ratePlan->group_rate_plan_id,
            usesChildPrices: ($ratePlan->pricing_basis->usesChildPrices() || $ratePlan->package_unit === PackageUnit::PerGuest),
            family: $ratePlan->pricing_basis->family(),
            pricingLabel: self::pricingLabel($ratePlan),
            extraAdultAmount: $ratePlan->extra_adult_amount,
            extraChildAmount: $ratePlan->extra_child_amount,
            singleSupplement: $ratePlan->single_supplement,
            archived: $ratePlan->archived_at !== null,
            status: $ratePlan->archived_at === null ? RatePlanStatus::Active : RatePlanStatus::Archived,
            isDerived: $ratePlan->parent_rate_plan_id !== null,
            checkChildPrices: $ratePlan->needs_child_price_review,
            isComplimentary: $ratePlan->is_complimentary,
            roomTypeIds: array_values(array_map(intval(...), $roomTypes->pluck('id')->all())),
            roomTypeNames: array_values(array_map(strval(...), $roomTypes->pluck('name')->all())),
            arrivalWeekdays: $arrivalWeekdays,
        );
    }

    private static function pricingLabel(RatePlan $ratePlan): string
    {
        if (
            $ratePlan->parent_rate_plan_id === null
            || ! $ratePlan->relationLoaded('parent')
            || $ratePlan->parent === null
            || $ratePlan->derivation === null
            || $ratePlan->derivation_value === null
        ) {
            return $ratePlan->pricing_basis->label();
        }

        $value = BigDecimal::of($ratePlan->derivation_value);
        $sign = $value->isNegative() ? '-' : '+';
        $formatted = rtrim(rtrim($value->abs()->__toString(), '0'), '.');
        $suffix = $ratePlan->derivation === RateDerivation::Percent ? '%' : '';

        return __('Follows :parent :change', [
            'parent' => $ratePlan->parent->name,
            'change' => $sign.$formatted.$suffix,
        ]);
    }
}
