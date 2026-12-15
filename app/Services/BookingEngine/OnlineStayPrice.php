<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Enums\Catalogues\SystemTransactionCode;
use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitNight;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Catalogues\CalculatedTax;
use App\Services\Catalogues\CheckInTaxRule;
use App\Services\Catalogues\TaxCalculationResult;
use App\Services\Folio\NightChargeQuote;
use App\Services\Folio\NightInclusions;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\RateQuote;
use Brick\Money\Money;
use Carbon\CarbonImmutable;

/**
 * The price of one room or bed for a stay, split into what the guest pays online and at the property. It quotes each
 * night with `NightChargeQuote`, on a unit that is not saved, so the offer shows what the folio will hold. A tax flagged
 * for desk collection on a room night is paid at the desk; every other tax is paid online.
 */
final class OnlineStayPrice
{
    public const string REFUSAL_NOT_PRICED = 'pricing_unavailable';

    public function __construct(
        private NightChargeQuote $nightChargeQuote,
        private CheckInTaxRule $checkInTaxRule,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
    ) {}

    public function context(Property $property): OnlinePriceContext
    {
        $property->loadMissing('settings');

        return new OnlinePriceContext(
            property: $property,
            roomCode: TransactionCode::query()
                ->where('property_id', $property->id)
                ->where('system_key', SystemTransactionCode::RoomRevenue->value)
                ->first(),
            taxes: $this->nightChargeQuote->propertyTaxes($property),
            rules: NightInclusions::load($property),
            flaggedTaxIds: array_values(array_map(intval(...), $this->checkInTaxRule->flaggedTaxes($property)->modelKeys())),
            businessDate: $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property),
        );
    }

    /**
     * @param  RatePlan  $plan  With `roomTypes` loaded as needed.
     * @param  RateQuote  $quote  A quote that was not refused.
     * @param  list<int>  $childAges
     */
    public function price(
        OnlinePriceContext $context,
        RatePlan $plan,
        RoomType $roomType,
        RateQuote $quote,
        CarbonImmutable $arrival,
        CarbonImmutable $departure,
        int $adults,
        array $childAges,
        ?string $nationality,
    ): OnlinePrice {
        if ($context->roomCode === null) {
            return OnlinePrice::refused(self::REFUSAL_NOT_PRICED);
        }

        $unit = (new ReservationUnit)->forceFill([
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'adults' => $adults,
            'children' => count($childAges),
        ]);
        $unit->setRelation('discount', null);
        $unit->setRelation('roomType', $roomType);
        /** @var list<TaxCalculationResult> $taxes */
        $taxes = [];

        foreach ($quote->nights as $index => $price) {
            $nightQuote = $this->nightChargeQuote->quote(
                $context->property,
                $context->taxes,
                $unit,
                $this->night($plan, $price),
                $index === 0,
                $context->roomCode,
                $nationality,
                'night:'.$index,
                [],
                $context->rules,
            );

            if ($nightQuote->isRefused()) {
                return OnlinePrice::refused((string) $nightQuote->refusal);
            }

            foreach ($nightQuote->charges as $charge) {
                $taxes[] = $charge->tax;
            }
        }

        return $this->split($context, $taxes);
    }

    private function night(RatePlan $plan, NightPrice $price): UnitNight
    {
        $night = (new UnitNight)->forceFill([
            'date' => $price->date,
            'rate_plan_id' => $plan->id,
            'base_amount' => (string) $price->base->getAmount(),
            'extra_amount' => (string) $price->extra->getAmount(),
            'supplement_amount' => (string) $price->supplement->getAmount(),
            'discount_amount' => (string) $price->discountAmount->getAmount(),
            'override_amount' => null,
        ]);

        return $night->setRelation('ratePlan', $plan);
    }

    /**
     * The online total is every charge with its tax, less the taxes paid at the desk. That also holds for an inclusive
     * flagged tax: it comes out of the price, so it is not paid twice.
     *
     * @param  list<TaxCalculationResult>  $results
     */
    private function split(OnlinePriceContext $context, array $results): OnlinePrice
    {
        $zero = Money::zero($context->property->settings->currency);
        $gross = $zero;
        $deskTotal = $zero;
        $exclusiveOnline = $zero;
        /** @var array<int, OnlineTaxLine> $online */
        $online = [];
        /** @var array<int, OnlineTaxLine> $desk */
        $desk = [];

        foreach ($results as $result) {
            if (! $result->isCalculated()) {
                return OnlinePrice::refused((string) $result->refusalReason);
            }

            $gross = $gross->plus($result->grossAmount);

            foreach ($result->taxes as $tax) {
                if (in_array($tax->taxId, $context->flaggedTaxIds, true)) {
                    $deskTotal = $deskTotal->plus($tax->amount);
                    $desk[$tax->taxId] = $this->added($desk[$tax->taxId] ?? null, $tax);

                    continue;
                }

                $online[$tax->taxId] = $this->added($online[$tax->taxId] ?? null, $tax);

                if (! $tax->inclusive) {
                    $exclusiveOnline = $exclusiveOnline->plus($tax->amount);
                }
            }
        }

        $onlineTotal = $gross->minus($deskTotal);

        return OnlinePrice::priced($onlineTotal->minus($exclusiveOnline), array_values($online), $onlineTotal, array_values($desk), $deskTotal);
    }

    private function added(?OnlineTaxLine $line, CalculatedTax $tax): OnlineTaxLine
    {
        return new OnlineTaxLine($tax->name, $line === null ? $tax->amount : $line->amount->plus($tax->amount), $tax->inclusive);
    }
}
