<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Enums\Catalogues\DiscountType;
use App\Enums\Catalogues\TaxRateType;
use App\Features\Packages;
use App\Models\Catalogues\Discount;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\Rates\RatePlanInclusion;
use App\Models\Reservations\UnitNight;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\BillableNight;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use App\Services\Packages\InclusionAllocator;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Illuminate\Support\Collection;
use Laravel\Pennant\Feature;

/**
 * Calculates the room line, stay/booking discounts, and taxes for one unit night without writing.
 */
final class NightChargeQuote
{
    public function __construct(
        private TaxCalculator $taxCalculator,
        private StayLedgerRepository $stays,
        private InclusionAllocator $allocator,
    ) {}

    /**
     * @return Collection<int, Tax>
     */
    public function propertyTaxes(Property $property): Collection
    {
        return $property->taxes()->with('applicableTransactionCodes:id')->get();
    }

    /**
     * @param  Collection<int, Tax>  $propertyTaxes
     * @param  list<int>|null  $waivedTaxIds  Optional preloaded waived tax IDs to avoid per-night queries.
     */
    public function quote(
        Property $property,
        Collection $propertyTaxes,
        BillableUnit $unit,
        BillableNight $night,
        bool $firstNight,
        TransactionCode $roomCode,
        ?string $nationality,
        ?string $key = null,
        ?array $waivedTaxIds = null,
    ): NightQuote {
        $currency = $property->settings !== null ? $property->settings->currency : 'MYR';
        $effectiveTaxes = $this->effectiveTaxesForUnit($propertyTaxes, $unit, $waivedTaxIds);

        $override = $night->nightOverrideAmount();
        $overridden = $override !== null;
        $gross = $overridden
            ? Money::of($override, $currency)
            : Money::of($night->nightBaseAmount(), $currency)
                ->plus($night->nightExtraAmount())
                ->plus($night->nightSupplementAmount());

        $key ??= 'night:'.$night->nightId();
        $inclusions = $this->includedCharges($property, $effectiveTaxes, $unit, $night, $gross, $firstNight, $roomCode, $nationality, $key);
        foreach ($inclusions as $charge) {
            $gross = $gross->minus($charge->unitAmount);
        }
        $stayDiscount = $overridden ? Money::zero($currency) : Money::of($night->nightDiscountAmount(), $currency);
        $net = $gross->minus($stayDiscount);

        if ($net->isNegative()) {
            return NightQuote::refused(NightQuote::REFUSAL_DISCOUNT_EXCEEDS_ROOM);
        }

        $discount = $unit->unitDiscount();
        $bookingDiscount = ($overridden || $discount === null)
            ? Money::zero($currency)
            : $this->bookingDiscount($discount, $net, $firstNight, $currency);

        $discounts = [];

        if ($stayDiscount->isPositive()) {
            $discounts[] = new QuotedDiscount($key.':stay-discount', null, 'Stay discount', $stayDiscount);
        }

        if ($bookingDiscount->isPositive() && $discount !== null) {
            $discounts[] = new QuotedDiscount($key.':discount', $discount->transaction_code_id, $discount->name, $bookingDiscount);
        }

        $entered = $net->minus($bookingDiscount);
        $tax = $this->calculateTax($property, $effectiveTaxes, $roomCode, $entered, $nationality);
        $shift = $tax->isCalculated() && $tax->netAmount !== null
            ? $entered->minus($tax->netAmount)
            : Money::zero($currency);

        $roomCharge = new QuotedCharge(
            key: $key,
            code: $roomCode,
            description: 'Room · '.$night->nightRatePlanName(),
            unitAmount: $gross,
            lineAmount: $gross->minus($shift),
            discounts: $discounts,
            tax: $tax,
        );

        return NightQuote::calculated([$roomCharge, ...$inclusions]);
    }

    /**
     * Remove waived taxes for this unit and apply bed_rate on flat taxes for Bed room types.
     *
     * @param  Collection<int, Tax>  $propertyTaxes
     * @param  list<int>|null  $waivedTaxIds
     * @return Collection<int, Tax>
     */
    private function effectiveTaxesForUnit(Collection $propertyTaxes, BillableUnit $unit, ?array $waivedTaxIds = null): Collection
    {
        $waivedIds = $waivedTaxIds ?? $this->stays->waivedTaxIdsForUnit($unit->unitId());
        $isBed = $unit->unitIsBed();

        return $propertyTaxes
            ->reject(static fn (Tax $tax): bool => in_array($tax->id, $waivedIds, true))
            ->map(static function (Tax $tax) use ($isBed): Tax {
                if (! $isBed || $tax->rate_type !== TaxRateType::Flat || $tax->bed_rate === null) {
                    return $tax;
                }

                $cloned = clone $tax;
                $cloned->rate = $tax->bed_rate;

                return $cloned;
            })
            ->values();
    }

    /** @param Collection<int,Tax> $taxes
     * @return list<QuotedCharge>
     */
    private function includedCharges(Property $property, Collection $taxes, BillableUnit $unit, BillableNight $night, Money $gross, bool $first, TransactionCode $room, ?string $nationality, string $key): array
    {
        $model = $night->asModel();
        if (! $model instanceof UnitNight || ! Feature::for($property)->active(Packages::class)) {
            return [];
        }
        $items = RatePlanInclusion::query()->where('property_id', $property->id)
            ->where('rate_plan_id', $model->rate_plan_id)->whereHas('ratePlan', fn ($q) => $q->packages())
            ->with('chargeItem.transactionCode')->orderBy('position')->get()->keyBy('id');
        $charges = [];
        foreach ($this->allocator->lines($items, $gross, $unit->unitGuestCount(), $first) as $id => $amount) {
            $item = $items->get($id)->chargeItem;
            $code = $item->transactionCode;
            abort_unless($item->property_id === $property->id && $code->property_id === $property->id, 404);
            $tax = $this->calculateTax($property, $taxes, $code, $amount, $nationality);
            $charges[] = new QuotedCharge($key.':inclusion:'.$id, $code, $item->name, $amount, $tax->netAmount ?? $amount, [], $tax, $room);
        }

        return $charges;
    }

    private function bookingDiscount(Discount $discount, Money $net, bool $firstNight, string $currency): Money
    {
        $zero = Money::zero($currency);

        return match ($discount->type) {
            DiscountType::Percent => $net->multipliedBy(BigDecimal::of((string) $discount->value)->dividedBy(100, 8), RoundingMode::HalfUp),
            DiscountType::Fixed => $firstNight ? Money::min(Money::of((string) $discount->value, $currency), $net) : $zero,
            DiscountType::Open => $zero,
        };
    }

    /**
     * @param  Collection<int, Tax>  $taxes
     */
    private function calculateTax(
        Property $property,
        Collection $taxes,
        TransactionCode $code,
        Money $entered,
        ?string $nationality,
    ): TaxCalculationResult {
        $applicable = $taxes->filter(static fn (Tax $tax): bool => $tax->applicableTransactionCodes->contains('id', $code->id));

        return $this->taxCalculator->calculateWithTaxes($property, $applicable, $entered, '1', $nationality);
    }
}
