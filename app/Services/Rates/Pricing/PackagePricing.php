<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PackageUnit;
use App\Enums\Rooms\SellUnit;
use App\Models\Rates\PackagePrice;
use App\Models\Rates\RatePlan;
use App\Services\Packages\InclusionAllocator;
use App\Services\Rates\RateQuote;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\AllocationMode;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

final class PackagePricing implements StayPricing
{
    public function __construct(private InclusionAllocator $allocator) {}

    /** @param non-empty-list<NightPrice> $nights
     * @return non-empty-list<NightPrice>
     */
    public function fit(RatePlan $plan, array $nights, int $guests): array
    {
        return $this->allocator->fit($plan, $nights, $guests);
    }

    public function discountUnits(StayContext $stay): int
    {
        return 1;
    }

    /** @return non-empty-list<NightPrice> */
    public function priceStay(StayContext $stay, CarbonImmutable $arrival, CarbonImmutable $departure): array
    {
        $count = (int) $arrival->diffInDays($departure, false);
        if ($count < 1 || $count !== $stay->ratePlan->fixed_nights) {
            throw new QuoteRefused('stay_length_mismatch');
        }

        [$base,$extra] = $this->amounts($stay, $arrival);
        $weights = array_fill(0, $count, 1);
        $bases = $base->allocate($weights, AllocationMode::FloorToFirst);
        $extras = $extra->allocate($weights, AllocationMode::FloorToFirst);
        $zero = Money::zero($stay->currency);
        $nights = [];
        foreach ($bases as $index => $share) {
            $nights[] = NightPrice::of($arrival->addDays($index), $share, $extras[$index], $zero);
        }

        if ($nights === []) {
            throw new QuoteRefused(RateQuote::REFUSAL_INVALID_STAY);
        }

        return $nights;
    }

    /** @return array{Money,Money} */
    public function amounts(StayContext $stay, CarbonImmutable $arrival): array
    {
        $plan = $stay->ratePlan;
        $pax = $stay->partyPax;
        $row = PackagePrice::query()->where('property_id', $plan->property_id)
            ->where('rate_plan_id', $plan->id)->where('room_type_id', $stay->roomType->id)
            ->where('arrival_from', '<=', $arrival->toDateString())->where('arrival_to', '>=', $arrival->toDateString())
            ->where(fn ($q) => $q->whereNull('min_pax')->orWhere('min_pax', '<=', $pax))
            ->where(fn ($q) => $q->whereNull('max_pax')->orWhere('max_pax', '>=', $pax))
            ->with(['childAmounts' => fn ($q) => $q->whereHas('ageGroup', fn ($groups) => $groups->where('property_id', $plan->property_id))])
            ->first() ?? throw new QuoteRefused('package_price_missing', $arrival);
        $price = Money::of($row->amount, $stay->currency);
        if ($stay->roomType->sell_unit === SellUnit::Bed) {
            $zero = Money::zero($stay->currency);
            if ($stay->adults === 0 && count($stay->childAgeGroupIds) === 1) {
                return [$zero, $this->child($stay, $row, $stay->childAgeGroupIds[0], $price, $arrival)];
            }
            $base = $price->multipliedBy($stay->beds);
            if ($stay->adults === 1 && $stay->beds === 1 && ! $stay->childAgeGroupIds && $pax === 1) {
                $base = $base->plus($this->percent($price, $plan->bed_single_supplement_percent ?? '0'));
            }

            return [$base, $zero];
        }
        if ($plan->package_unit === PackageUnit::PerRoom) {
            $extraAdults = max(0, $stay->adults - $stay->roomType->base_occupancy);
            $extra = Money::of($plan->extra_adult_amount, $stay->currency)->multipliedBy($extraAdults)
                ->plus(Money::of($plan->extra_child_amount, $stay->currency)->multipliedBy(count($stay->childAgeGroupIds)));

            return [$price, $extra];
        }

        return $this->perGuest($stay, $row, $price, $arrival);
    }

    /** @return array{Money,Money} */
    private function perGuest(StayContext $stay, PackagePrice $row, Money $price, CarbonImmutable $arrival): array
    {
        $plan = $stay->ratePlan;
        $base = $price->multipliedBy($stay->adults);
        $extra = Money::zero($stay->currency);
        $paying = $stay->adults;
        $adultRate = $paying === 1 && $plan->child_with_one_adult_pays_adult;
        foreach ($stay->childAgeGroupIds as $group) {
            $child = $this->child($stay, $row, $group, $price, $arrival);
            if ($child->isZero()) {
                continue;
            }
            $paying++;
            $extra = $extra->plus($adultRate ? $price : $child);
            $adultRate = false;
        }
        if ($row->min_guests !== null && $paying < $row->min_guests) {
            throw new QuoteRefused('package_min_guests', $arrival);
        }
        if ($stay->adults === 1 && ! $stay->sharesWithChild) {
            $base = $base->plus($plan->single_supplement_percent === null ? Money::of($plan->single_supplement, $stay->currency) : $this->percent($price, $plan->single_supplement_percent));
        }

        return [$base, $extra];
    }

    private function child(StayContext $stay, PackagePrice $row, int $group, Money $price, CarbonImmutable $arrival): Money
    {
        $override = $row->childAmounts->firstWhere('property_age_group_id', $group);
        if ($override !== null) {
            return Money::of($override->amount, $stay->currency);
        }
        $band = $stay->ratePlan->childPrices->firstWhere('property_age_group_id', $group);
        if (! $band || ($band->pricing !== AgeBandPricing::Free && $band->value === null)) {
            throw new QuoteRefused(RateQuote::REFUSAL_CHILD_PRICE_MISSING, $arrival);
        }

        return match ($band->pricing) {
            AgeBandPricing::Free => Money::zero($stay->currency),
            AgeBandPricing::Fixed => Money::of((string) $band->value, $stay->currency),
            AgeBandPricing::Percent => $this->percent($price, (string) $band->value),
        };
    }

    private function percent(Money $amount, string $percent): Money
    {
        return $amount->multipliedBy(BigDecimal::of($percent)->dividedBy(100, 8), RoundingMode::HalfUp);
    }
}
