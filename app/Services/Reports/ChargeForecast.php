<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\Catalogues\SystemTransactionCode as Code;
use App\Enums\Catalogues\TransactionCategory;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Folio\FolioLine;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitAddOn;
use App\Models\Reservations\UnitNight;
use App\Services\Catalogues\CalculatedTax;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\DayUseChargeQuote;
use App\Services\Folio\NightChargeQuote;
use App\Services\Folio\NightInclusions;
use App\Services\Folio\NightQuote;
use App\Services\Reservations\UnitNationality;
use Brick\Math\BigDecimal;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The charges the bookings will post on each date before they are posted: the unposted nights, day use and scheduled
 * add-ons of the units that hold inventory. Each night is quoted by `NightChargeQuote` and each day use by
 * `DayUseChargeQuote`, the same classes the night audit posts with, so a forecast never differs from what will post at
 * today's prices and taxes. A night already on a folio is never quoted again.
 */
final class ChargeForecast
{
    /** @var Collection<int, Tax> */
    private Collection $propertyTaxes;

    private ?TransactionCode $roomCode = null;

    private ?TransactionCode $dayUseCode = null;

    public function __construct(
        private NightChargeQuote $nightChargeQuote,
        private DayUseChargeQuote $dayUseChargeQuote,
        private TaxCalculator $taxCalculator,
        private UnitNationality $unitNationality,
    ) {}

    /**
     * @return array<string, array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}> Keyed by `Y-m-d`
     */
    public function between(Property $property, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $codes = TransactionCode::query()
            ->where('property_id', $property->id)
            ->whereIn('system_key', [Code::RoomRevenue->value, Code::DayUseRevenue->value])
            ->get()
            ->keyBy('system_key');
        $this->roomCode = $codes->get(Code::RoomRevenue->value);
        $this->dayUseCode = $codes->get(Code::DayUseRevenue->value);
        $currency = (string) ($property->loadMissing('settings')->settings->currency ?? 'MYR');
        $this->propertyTaxes = $this->nightChargeQuote->propertyTaxes($property);
        $rules = NightInclusions::load($property);
        $units = $this->units($property, $from, $to);
        $posted = $this->postedKeys($units);
        $nationalities = $this->unitNationality->forUnits($units);
        $totals = [];

        foreach ($units as $unit) {
            $nationality = $nationalities[$unit->id] ?? null;
            $waived = array_values(array_map(intval(...), $unit->taxWaivers->pluck('tax_id')->all()));

            foreach ($this->roomCode === null ? [] : $unit->nights as $index => $night) {
                $date = $night->date->toDateString();

                if ($date < $from->toDateString() || $date > $to->toDateString() || $posted->has('night:'.$night->id)) {
                    continue;
                }

                $this->addQuote($totals, $date, $this->nightChargeQuote->quote($property, $this->propertyTaxes, $unit, $night, $index === 0, $this->roomCode, $nationality, null, $waived, $rules));
            }

            $dayUse = $unit->stay_type === StayType::DayUse ? $unit->dayUse : null;

            if ($dayUse !== null && $this->dayUseCode !== null && $dayUse->date->betweenIncluded($from, $to) && ! $posted->has('dayuse:'.$unit->id)) {
                $this->addQuote($totals, $dayUse->date->toDateString(), $this->dayUseChargeQuote->quote($property, $this->propertyTaxes, $unit, (string) $dayUse->amount, $dayUse->starts_at, $dayUse->ends_at, $this->dayUseCode, $nationality, $waived));
            }

            foreach ($unit->addOns as $addOn) {
                $date = ($addOn->service_date ?? $unit->arrival_date)->toDateString();

                if ($date >= $from->toDateString() && $date <= $to->toDateString()) {
                    $this->addAddOn($totals, $date, $property, $addOn, $currency, $nationality);
                }
            }
        }

        return $totals;
    }

    /**
     * @return \Illuminate\Database\Eloquent\Collection<int, ReservationUnit>
     */
    private function units(Property $property, CarbonImmutable $from, CarbonImmutable $to): \Illuminate\Database\Eloquent\Collection
    {
        return ReservationUnit::query()
            ->where('reservation_units.property_id', $property->id)
            ->whereIn('reservation_units.status', array_map(static fn (UnitStatus $status): string => $status->value, UnitStatus::holdingInventory()))
            ->where('reservation_units.arrival_date', '<=', $to->toDateString())
            ->where('reservation_units.departure_date', '>=', $from->toDateString())
            ->with([
                'reservation', 'discount', 'taxWaivers', 'dayUse',
                'nights' => static fn ($nights) => $nights->orderBy('date')->with('ratePlan'),
                'addOns' => static fn ($addOns) => $addOns->whereNull('folio_line_id')->with('chargeItem.transactionCode'),
            ])
            ->get();
    }

    /**
     * @param  Collection<int, ReservationUnit>  $units
     * @return Collection<string, int>
     */
    private function postedKeys(Collection $units): Collection
    {
        $keys = [
            ...$units->flatMap(static fn (ReservationUnit $unit): array => $unit->nights->map(static fn (UnitNight $night): string => 'night:'.$night->id)->all())->all(),
            ...$units->filter(static fn (ReservationUnit $unit): bool => $unit->stay_type === StayType::DayUse)->map(static fn (ReservationUnit $unit): string => 'dayuse:'.$unit->id)->all(),
        ];

        return $keys === [] ? collect() : FolioLine::query()->whereIn('idempotency_key', $keys)->pluck('idempotency_key')->flip();
    }

    /**
     * @param  array<string, array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}>  $totals
     */
    private function addQuote(array &$totals, string $date, NightQuote $quote): void
    {
        foreach ($quote->isRefused() ? [] : $quote->charges as $charge) {
            $net = array_reduce($charge->discounts, static fn (Money $amount, $discount): Money => $amount->minus($discount->amount), $charge->lineAmount);
            $bucket = $this->roomCode !== null && $charge->code->id === $this->roomCode->id ? 'room' : 'extra';
            $this->add($totals, $date, $bucket, BigDecimal::of((string) $net->getAmount()));

            if ($bucket === 'extra' && $charge->code->category === TransactionCategory::FoodAndBeverage) {
                $this->add($totals, $date, 'food', BigDecimal::of((string) $net->getAmount()));
            }

            $this->add($totals, $date, 'tax', $this->taxOf($charge->tax->isCalculated() ? $charge->tax->taxes : []));
        }
    }

    /**
     * @param  array<string, array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}>  $totals
     */
    private function addAddOn(array &$totals, string $date, Property $property, UnitAddOn $addOn, string $currency, ?string $nationality): void
    {
        $code = $addOn->chargeItem->transactionCode;
        $entered = Money::of($addOn->unit_amount, $currency)->multipliedBy($addOn->quantity);
        $taxes = $this->propertyTaxes->filter(static fn (Tax $tax): bool => $tax->applicableTransactionCodes->contains('id', $code->id));
        $tax = $this->taxCalculator->calculateWithTaxes($property, $taxes, $entered, (string) $addOn->quantity, $nationality);
        $net = $tax->isCalculated() && $tax->netAmount !== null ? $tax->netAmount->getAmount() : $entered->getAmount();
        $this->add($totals, $date, 'extra', BigDecimal::of((string) $net));

        if ($code->category === TransactionCategory::FoodAndBeverage) {
            $this->add($totals, $date, 'food', BigDecimal::of((string) $net));
        }

        $this->add($totals, $date, 'tax', $this->taxOf($tax->isCalculated() ? $tax->taxes : []));
    }

    /**
     * @param  list<CalculatedTax>  $taxes
     */
    private function taxOf(array $taxes): BigDecimal
    {
        return array_reduce($taxes, static fn (BigDecimal $sum, $tax): BigDecimal => $sum->plus((string) $tax->amount->getAmount()), BigDecimal::zero());
    }

    /**
     * @param  array<string, array{room: BigDecimal, extra: BigDecimal, food: BigDecimal, tax: BigDecimal}>  $totals
     * @param  'room'|'extra'|'food'|'tax'  $bucket
     */
    private function add(array &$totals, string $date, string $bucket, BigDecimal $amount): void
    {
        $totals[$date] ??= ['room' => BigDecimal::zero(), 'extra' => BigDecimal::zero(), 'food' => BigDecimal::zero(), 'tax' => BigDecimal::zero()];
        $totals[$date][$bucket] = $totals[$date][$bucket]->plus($amount);
    }
}
