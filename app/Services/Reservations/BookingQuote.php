<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Actions\Reservations\ReservationResult;
use App\Data\Reservations\BookingQuoteData;
use App\Data\Reservations\BookingQuoteNightData;
use App\Data\Reservations\NewAddOnData;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rooms\SellUnit;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\Availability\AvailabilityService;
use App\Services\Availability\DayUseAvailability;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Catalogues\ChargeChildPrices;
use App\Services\Catalogues\ChargeQuantityResolver;
use App\Services\Rates\DayUseOffers;
use App\Services\Rates\Pricing\NightPrice;
use App\Services\Rates\RateQuote;
use App\Services\Rates\RateQuoteRequest;
use App\Services\Rates\RateQuoteService;
use App\Services\Rates\RestrictionCheck;
use Brick\Math\RoundingMode;
use Brick\Money\Money;
use Brick\Money\SplitMode;
use Carbon\CarbonImmutable;

/**
 * Stateless server-side quote for one booking line (overnight or day-use), matching AddUnit pricing.
 */
final class BookingQuote
{
    public function __construct(
        private RateQuoteService $rateQuoteService,
        private RestrictionCheck $restrictionCheck,
        private AvailabilityService $availability,
        private ReservationRefusals $refusals,
        private ChargeQuantityResolver $quantityResolver,
        private ChargeChildPrices $childPrices,
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private DayUseAvailability $dayUseAvailability,
        private DayUseOffers $dayUseOffers,
    ) {}

    /**
     * @param  list<int>  $childAges
     * @param  list<NewAddOnData>  $addOns
     */
    public function line(
        Property $property,
        int $roomTypeId,
        int $ratePlanId,
        CarbonImmutable $arrival,
        CarbonImmutable $departure,
        int $adults,
        array $childAges,
        int $beds,
        array $addOns = [],
        ?string $overrideTotal = null,
        bool $wholeRoom = false,
    ): BookingQuoteData {
        $beds = max(1, $beds);
        $roomType = RoomType::query()->where('property_id', $property->id)->active()->find($roomTypeId);
        $ratePlan = RatePlan::query()->where('property_id', $property->id)->find($ratePlanId);

        if ($roomType === null || $ratePlan === null) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND), $beds);
        }

        if (! $ratePlan->roomTypes()->whereKey($roomType->id)->exists()) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED), $beds);
        }

        $arrival = $arrival->startOfDay();
        $departure = $departure->startOfDay();

        if ($departure->lte($arrival)) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_INVALID_STAY), $beds);
        }

        if ($overrideTotal !== null && preg_match('/^\d+(\.\d{1,2})?$/', $overrideTotal) !== 1) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_OVERRIDE_INVALID), $beds);
        }

        $quote = $this->rateQuoteService->quote(new RateQuoteRequest(
            $ratePlan,
            $roomType,
            $arrival,
            $departure,
            $adults,
            $childAges,
            1,
        ));

        if ($quote->isRefused()) {
            return BookingQuoteData::refused($this->refusals->errors((string) $quote->refusal, $quote->refusalDate), $beds);
        }

        $lineOverride = $wholeRoom && $overrideTotal !== null ? Money::of($overrideTotal, $quote->total->getCurrency()) : null;
        $unitTotal = match (true) {
            $lineOverride !== null => $lineOverride->split($beds, SplitMode::ToFirst)[0],
            $overrideTotal === null => $quote->total,
            default => Money::of($overrideTotal, $quote->total->getCurrency()),
        };

        return new BookingQuoteData(
            nights: array_map(static fn (NightPrice $night): BookingQuoteNightData => new BookingQuoteNightData(
                date: $night->date->toDateString(),
                base: (string) $night->base->getAmount(),
                extra: (string) $night->extra->getAmount(),
                supplement: (string) $night->supplement->getAmount(),
                discount: (string) $night->discountAmount->getAmount(),
                amount: (string) $night->net()->getAmount(),
            ), $quote->nights),
            unitTotal: (string) $unitTotal->getAmount(),
            lineTotal: (string) ($lineOverride ?? $unitTotal->multipliedBy($beds))->getAmount(),
            addOnsTotal: (string) $this->addOnsTotal($property, $addOns, $arrival, $departure, $adults, $childAges, $quote->total->getCurrency()->getCurrencyCode())->multipliedBy($beds)->getAmount(),
            isOverridden: $overrideTotal !== null,
            beds: $beds,
            violations: $this->restrictionCheck->violations($property->id, $ratePlan->id, $roomType->id, $arrival, $departure),
            available: $this->availability->availableForStay($roomType, $arrival, $departure),
            errors: [],
        );
    }

    /**
     * @param  list<int>  $childAges
     * @param  list<NewAddOnData>  $addOns
     */
    public function dayUseLine(
        Property $property,
        int $roomTypeId,
        int $ratePlanId,
        CarbonImmutable $date,
        string $startTime,
        int $hours,
        int $adults,
        array $childAges,
        array $addOns = [],
        ?string $overrideTotal = null,
    ): BookingQuoteData {
        $roomType = RoomType::query()->where('property_id', $property->id)->active()->find($roomTypeId);
        $ratePlan = RatePlan::query()->where('property_id', $property->id)->find($ratePlanId);

        if ($roomType === null || $ratePlan === null || $roomType->sell_unit !== SellUnit::Room) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_ROOM_TYPE_NOT_FOUND));
        }

        if (! $ratePlan->roomTypes()->whereKey($roomType->id)->exists()) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_RATE_PLAN_NOT_LINKED));
        }

        $enteredPrice = $ratePlan->pricing_basis !== PricingBasis::DayUse;

        if ($enteredPrice && (! in_array($ratePlan->pricing_basis, [PricingBasis::PerRoom, PricingBasis::PerGuest], true) || $ratePlan->archived_at !== null)) {
            return BookingQuoteData::refused($this->refusals->errors(RateQuote::REFUSAL_PLAN_NOT_DAY_USE));
        }

        $blockRefusal = $enteredPrice
            ? $this->dayUseOffers->enteredRefusal($startTime, $hours)
            : $this->dayUseOffers->refusal($ratePlan, $startTime, $hours, $date);

        if ($blockRefusal !== null) {
            return BookingQuoteData::refused($this->refusals->errors($blockRefusal));
        }

        $date = $date->startOfDay();
        $quotedAmount = null;

        if ($enteredPrice) {
            $currency = $property->settings->currency;
        } else {
            $quote = $this->rateQuoteService->quoteDayUse(
                $roomType,
                $ratePlan,
                $date,
                $hours,
                ignoreStopSell: true,
                ignoreHoursLimit: $this->dayUseOffers->isLate($property, $date, $startTime),
            );

            if ($quote->isRefused()) {
                return BookingQuoteData::refused($this->refusals->errors((string) $quote->refusal, $quote->refusalDate));
            }

            $quotedAmount = $quote->amount;
            $currency = $quote->amount->getCurrency()->getCurrencyCode();
        }

        $startsAt = DayUseOffers::time(DayUseOffers::minutes($startTime));
        $endsAt = (string) DayUseOffers::endsAt($startsAt, $hours);

        if ($overrideTotal !== null && preg_match('/^\d+(\.\d{1,2})?$/', $overrideTotal) !== 1) {
            return BookingQuoteData::refused($this->refusals->errors(ReservationResult::REFUSAL_OVERRIDE_INVALID));
        }

        $price = $overrideTotal === null ? $quotedAmount : Money::of($overrideTotal, $currency);
        $total = (string) ($price ?? Money::zero($currency))->getAmount();

        return new BookingQuoteData(
            nights: [],
            unitTotal: $total,
            lineTotal: $total,
            addOnsTotal: (string) $this->addOnsTotal($property, $addOns, $date, $date, $adults, $childAges, $currency)->getAmount(),
            isOverridden: $overrideTotal !== null,
            beds: 1,
            violations: $enteredPrice ? [] : $this->restrictionCheck->dayUseViolations($property->id, $ratePlan->id, $roomType->id, $date),
            available: count($this->dayUseAvailability->freeRooms($roomType, $date, $startsAt, $endsAt)),
            errors: [],
        );
    }

    /**
     * @param  list<NewAddOnData>  $addOns
     * @param  list<int>  $childAges
     */
    private function addOnsTotal(
        Property $property,
        array $addOns,
        CarbonImmutable $arrival,
        CarbonImmutable $departure,
        int $adults,
        array $childAges,
        string $currency,
    ): Money {
        $total = Money::zero($currency);

        if ($addOns === []) {
            return $total;
        }

        $businessDate = $this->currentBusinessDate->date($property) ?? $this->propertyToday->date($property);
        $items = ChargeItem::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereIn('id', array_map(static fn (NewAddOnData $addOn): int => $addOn->chargeItemId, $addOns))
            ->get()
            ->keyBy('id');

        foreach ($addOns as $addOn) {
            $item = $items->get($addOn->chargeItemId);
            $amount = $addOn->unitAmount ?? $item?->default_amount;

            if ($item === null || $amount === null || preg_match('/^\d+(\.\d{1,2})?$/', (string) $amount) !== 1) {
                continue;
            }

            $price = Money::of((string) $amount, $currency, roundingMode: RoundingMode::Down);
            $default = $item->default_amount === null ? null : Money::of($item->default_amount, $currency);
            $split = $this->childPrices->split($item, $childAges, count($childAges));

            foreach ($this->quantityResolver->rows($item->charging_unit, $arrival, $departure, $adults, count($childAges), $businessDate, $addOn->quantity, $addOn->serviceDate, $split) as $row) {
                $rowPrice = $this->childPrices->rowAmount($row['child_price'], $price, $default);
                $total = $total->plus($rowPrice->multipliedBy($row['quantity']));
            }
        }

        return $total;
    }
}
