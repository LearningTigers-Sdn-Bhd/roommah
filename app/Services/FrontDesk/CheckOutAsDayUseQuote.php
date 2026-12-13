<?php

declare(strict_types=1);

namespace App\Services\FrontDesk;

use App\Actions\FrontDesk\UnitStayResult;
use App\Data\FrontDesk\CheckOutAsDayUsePreviewData;
use App\Enums\Rates\PricingBasis;
use App\Enums\Reservations\StayType;
use App\Enums\Reservations\UnitStatus;
use App\Enums\Rooms\SellUnit;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\ReservationUnit;
use App\Services\BusinessDates\CurrentBusinessDate;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\RateQuoteService;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Validates and quotes converting a same-day CheckedIn overnight room unit into a DayUse block.
 */
final class CheckOutAsDayUseQuote
{
    public function __construct(
        private CurrentBusinessDate $currentBusinessDate,
        private PropertyToday $propertyToday,
        private RateQuoteService $rateQuoteService,
    ) {}

    public function quote(
        ReservationUnit $unit,
        ?string $start = null,
        ?string $end = null,
        ?string $amount = null,
        ?int $ratePlanId = null,
        bool $noPlan = false,
    ): CheckOutAsDayUsePreviewData {
        if ($unit->status !== UnitStatus::CheckedIn) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_INVALID_STATUS);
        }

        if ($unit->stay_type === StayType::DayUse) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_DAY_USE_UNIT);
        }

        $roomType = $unit->roomType()->firstOrFail();

        if ($roomType->sell_unit === SellUnit::Bed) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_BED_UNIT);
        }

        $property = $unit->property()->with('settings')->firstOrFail();
        $businessDate = $this->currentBusinessDate->date($property);

        if ($businessDate === null) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_NO_BUSINESS_DATE);
        }

        $date = $businessDate->toDateString();

        if ($unit->arrival_date->toDateString() !== $date || $unit->departure_date->toDateString() <= $date) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_NOT_SAME_DAY);
        }

        if ($this->propertyToday->date($property)->toDateString() !== $date) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_PAST_MIDNIGHT);
        }

        $timeZone = $property->settings->time_zone ?? (string) config('app.timezone');
        $startTime = $start ?? ($unit->checked_in_at?->setTimezone($timeZone)->format('H:i') ?? '09:00');
        $endTime = $end ?? CarbonImmutable::now($timeZone)->format('H:i');

        if (substr($startTime, 0, 5) >= '23:00') {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_START_TIME_INVALID);
        }

        $startCarbon = CarbonImmutable::parse($date.' '.substr($startTime, 0, 5), $timeZone);
        $endCarbon = CarbonImmutable::parse($date.' '.substr($endTime, 0, 5), $timeZone);

        if (! $endCarbon->gt($startCarbon)) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_HOURS_INVALID);
        }

        $minutes = (int) $startCarbon->diffInMinutes($endCarbon);
        $hours = max(1, (int) ceil($minutes / 60));
        $midnight = $startCarbon->startOfDay()->addDay();
        $midnightLimited = false;

        if ($startCarbon->addHours($hours)->gte($midnight)) {
            $maxHours = (int) floor($startCarbon->diffInMinutes($midnight->subMinute()) / 60);
            $hours = max(1, $maxHours);
            $midnightLimited = true;
        }

        $blockEndCarbon = $startCarbon->addHours($hours);
        $blockEnd = $blockEndCarbon->format('H:i:00');
        $startFormatted = $startCarbon->format('H:i:00');

        $plans = RatePlan::query()
            ->where('property_id', $property->id)
            ->active()
            ->where('pricing_basis', PricingBasis::DayUse->value)
            ->whereHas('roomTypes', static fn ($q) => $q->where('room_types.id', $roomType->id))
            ->ordered()
            ->get();

        $planOptions = [];
        $defaultPlan = null;
        $defaultPrice = null;

        foreach ($plans as $plan) {
            $quoted = $this->rateQuoteService->quoteDayUse(
                $roomType,
                $plan,
                $businessDate,
                $hours,
                ignoreStopSell: true,
            );
            $price = $quoted->isRefused() || $quoted->amount === null ? null : (string) $quoted->amount->getAmount();
            $planOptions[] = [
                'id' => $plan->id,
                'name' => $plan->name,
                'price' => $price,
                'disabledReason' => $quoted->isRefused() ? $quoted->refusal : null,
            ];

            if ($defaultPlan === null && $price !== null) {
                $defaultPlan = $plan->id;
                $defaultPrice = $price;
            }
        }

        $chosenPlanId = null;
        $planPrice = null;

        if (! $noPlan) {
            if ($ratePlanId !== null) {
                $match = array_find($planOptions, static fn (array $opt): bool => $opt['id'] === $ratePlanId);

                if ($match === null) {
                    return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_RATE_PLAN_NOT_LINKED);
                }

                if ($match['price'] === null) {
                    return CheckOutAsDayUsePreviewData::refused((string) ($match['disabledReason'] ?? UnitStayResult::REFUSAL_AMOUNT_REQUIRED));
                }

                $chosenPlanId = $match['id'];
                $planPrice = $match['price'];
            } else {
                $chosenPlanId = $defaultPlan;
                $planPrice = $defaultPrice;
            }
        }

        $finalAmount = $amount !== null
            ? (string) BigDecimal::of($amount)->toScale(2)
            : $planPrice;

        if ($finalAmount === null) {
            return CheckOutAsDayUsePreviewData::refused(UnitStayResult::REFUSAL_AMOUNT_REQUIRED);
        }

        $overrideAmount = $chosenPlanId === null || ($amount !== null && $planPrice !== null && ! BigDecimal::of($amount)->isEqualTo($planPrice))
            ? $finalAmount
            : null;

        return new CheckOutAsDayUsePreviewData(
            refusal: null,
            date: $date,
            start: $startFormatted,
            end: $endCarbon->format('H:i:00'),
            blockEnd: $blockEnd,
            hours: $hours,
            ratePlanId: $chosenPlanId,
            planPrice: $planPrice,
            amount: $finalAmount,
            overrideAmount: $overrideAmount,
            midnightLimited: $midnightLimited,
            planOptions: $planOptions,
        );
    }
}
