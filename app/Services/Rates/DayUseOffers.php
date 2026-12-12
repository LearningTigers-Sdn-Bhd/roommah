<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Data\Rates\DayUseOfferData;
use App\Enums\Rates\PricingBasis;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Services\BusinessDates\PropertyToday;
use Carbon\CarbonInterface;

/**
 * Resolves valid day-use hour offers for a rate plan, room type, date, and start time.
 */
final class DayUseOffers
{
    public const string REFUSAL_START_TIME_INVALID = 'start_time_invalid';

    public const string REFUSAL_OUTSIDE_SOLD_BETWEEN = 'outside_sold_between';

    public function __construct(private PropertyToday $propertyToday) {}

    public static function minutes(string $time): int
    {
        return ((int) substr($time, 0, 2)) * 60 + (int) substr($time, 3, 2);
    }

    public static function time(int $minutes): string
    {
        return sprintf('%02d:%02d:00', intdiv($minutes, 60), $minutes % 60);
    }

    public static function endsAt(string $startTime, int $hours): ?string
    {
        $end = self::minutes($startTime) + $hours * 60;

        return $end >= 24 * 60 ? null : self::time($end);
    }

    public function isLate(Property $property, CarbonInterface $date, string $startTime): bool
    {
        $now = $this->propertyToday->now($property);

        if ($date->toDateString() < $now->toDateString()) {
            return true;
        }

        return $date->toDateString() === $now->toDateString()
            && preg_match('/^\d{2}:\d{2}/', $startTime) === 1
            && self::minutes($startTime) < $now->hour * 60 + $now->minute;
    }

    public function enteredRefusal(string $startTime, int $hours): ?string
    {
        if (preg_match('/^\d{2}:(00|30)(:00)?$/', $startTime) !== 1 || self::minutes($startTime) >= 24 * 60 || self::endsAt($startTime, $hours) === null) {
            return self::REFUSAL_START_TIME_INVALID;
        }

        return $hours < 1 ? RateQuote::REFUSAL_HOURS_NOT_SOLD : null;
    }

    public function refusal(RatePlan $plan, string $startTime, int $hours, ?CarbonInterface $date = null): ?string
    {
        if ($date !== null && $plan->pricing_basis === PricingBasis::DayUse && $this->isLate($plan->property, $date, $startTime)) {
            return $this->enteredRefusal($startTime, $hours);
        }

        if (preg_match('/^\d{2}:(00|30)(:00)?$/', $startTime) !== 1 || self::minutes($startTime) >= 24 * 60 || self::endsAt($startTime, $hours) === null) {
            return self::REFUSAL_START_TIME_INVALID;
        }

        if ($plan->pricing_basis !== PricingBasis::DayUse || $hours < ($plan->day_use_min_hours ?? 1) || $hours > ($plan->day_use_max_hours ?? 24)) {
            return RateQuote::REFUSAL_HOURS_NOT_SOLD;
        }

        $endsAt = self::endsAt($startTime, $hours);

        if ($plan->day_use_from !== null && $plan->day_use_until !== null
            && (self::minutes($startTime) < self::minutes($plan->day_use_from) || self::minutes((string) $endsAt) > self::minutes($plan->day_use_until))) {
            return self::REFUSAL_OUTSIDE_SOLD_BETWEEN;
        }

        return null;
    }

    /**
     * @return list<DayUseOfferData>
     */
    public function forStart(RatePlan $plan, RoomType $roomType, CarbonInterface $date, string $startTime): array
    {
        if ($plan->pricing_basis !== PricingBasis::DayUse || ! $plan->roomTypes()->whereKey($roomType->id)->exists()) {
            return [];
        }

        $rate = Rate::query()
            ->where('rate_plan_id', $plan->id)
            ->where('room_type_id', $roomType->id)
            ->whereDate('date', $date->toDateString())
            ->first();

        if ($rate === null) {
            return [];
        }

        $prices = RateHourPrice::query()->where('rate_id', $rate->id)->orderBy('hours')->pluck('amount', 'hours');
        $offers = [];
        $late = $this->isLate($plan->property, $date, $startTime);

        for ($hours = $late ? 1 : $plan->day_use_min_hours ?? 1; $hours <= ($late ? 24 : $plan->day_use_max_hours ?? 24); $hours++) {
            $endsAt = self::endsAt($startTime, $hours);

            if (! $prices->has($hours) || $endsAt === null || $this->refusal($plan, $startTime, $hours, $date) !== null) {
                continue;
            }

            $offers[] = new DayUseOfferData($hours, (string) $prices->get($hours), substr($endsAt, 0, 5));
        }

        return $offers;
    }
}
