<?php

declare(strict_types=1);

namespace App\Services\Folio;

use App\Enums\Catalogues\TaxRateType;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\BillableUnit;
use App\Services\Folio\Contracts\StayLedgerRepository;
use Brick\Money\Money;
use Illuminate\Support\Collection;

/**
 * Calculates the charge and taxes for one day-use block without writing.
 * Reused by scheduled statement rows and booking summaries.
 */
final class DayUseChargeQuote
{
    public function __construct(
        private TaxCalculator $taxCalculator,
        private StayLedgerRepository $stays,
    ) {}

    /**
     * @param  Collection<int, Tax>  $propertyTaxes
     * @param  list<int>|null  $waivedTaxIds
     */
    public function quote(
        Property $property,
        Collection $propertyTaxes,
        BillableUnit $unit,
        string $amount,
        string $startsAt,
        string $endsAt,
        TransactionCode $dayUseCode,
        ?string $nationality,
        ?array $waivedTaxIds = null,
    ): NightQuote {
        $currency = $property->settings !== null ? $property->settings->currency : 'MYR';
        $effectiveTaxes = $this->effectiveTaxesForUnit($propertyTaxes, $unit, $waivedTaxIds);

        $gross = Money::of($amount, $currency);
        $key = 'dayuse:'.$unit->unitId();
        $description = __('Day use').' · '.substr($startsAt, 0, 5).'–'.substr($endsAt, 0, 5);
        $tax = $this->calculateTax($property, $effectiveTaxes, $dayUseCode, $gross, $nationality);
        $shift = $tax->isCalculated() && $tax->netAmount !== null
            ? $gross->minus($tax->netAmount)
            : Money::zero($currency);

        return NightQuote::calculated([
            new QuotedCharge(
                key: $key,
                code: $dayUseCode,
                description: $description,
                unitAmount: $gross,
                lineAmount: $gross->minus($shift),
                discounts: [],
                tax: $tax,
            ),
        ]);
    }

    /**
     * @param  Collection<int, Tax>  $propertyTaxes
     * @param  list<int>|null  $waivedTaxIds
     * @return Collection<int, Tax>
     */
    private function effectiveTaxesForUnit(Collection $propertyTaxes, BillableUnit $unit, ?array $waivedTaxIds): Collection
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
