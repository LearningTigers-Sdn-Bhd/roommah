<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\Weekday;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlanArrivalWeekday;
use Carbon\CarbonInterface;

/**
 * Checks selling restrictions on the exact affected dates:
 * - stop_sell: occupied nights only (arrival .. departure - 1)
 * - arrival weekdays, closed_to_arrival, min_stay, max_stay: arrival date
 * - closed_to_departure: checkout (departure) date
 * - day use: stop_sell on the block date only
 */
final class RestrictionCheck
{
    /**
     * @return list<string>
     */
    public function dayUseViolations(int $propertyId, int $ratePlanId, int $roomTypeId, CarbonInterface $date): array
    {
        $stopped = Rate::query()
            ->where('property_id', $propertyId)
            ->where('rate_plan_id', $ratePlanId)
            ->where('room_type_id', $roomTypeId)
            ->whereDate('date', $date->toDateString())
            ->where('stop_sell', true)
            ->exists();

        return $stopped ? [(string) __('Not for sale on :date.', ['date' => $date->format('d M Y')])] : [];
    }

    /**
     * @return list<string>
     */
    public function violations(
        int $propertyId,
        int $ratePlanId,
        int $roomTypeId,
        CarbonInterface $arrival,
        CarbonInterface $departure,
    ): array {
        $arrival = $arrival->toImmutable()->startOfDay();
        $departure = $departure->toImmutable()->startOfDay();
        $nights = (int) $arrival->diffInDays($departure);

        if ($nights < 1) {
            return [];
        }

        $rates = Rate::query()
            ->where('property_id', $propertyId)
            ->where('rate_plan_id', $ratePlanId)
            ->where('room_type_id', $roomTypeId)
            ->whereBetween('date', [$arrival->toDateString(), $departure->toDateString()])
            ->get()
            ->keyBy(static fn (Rate $rate): string => $rate->date->toDateString());

        $violations = [];

        for ($date = $arrival; $date->lt($departure); $date = $date->addDay()) {
            if ($rates->get($date->toDateString())?->stop_sell) {
                $violations[] = (string) __('Not for sale on :date.', ['date' => $date->format('d M Y')]);
            }
        }

        $allowedDays = RatePlanArrivalWeekday::query()
            ->whereRelation('ratePlan', 'property_id', $propertyId)
            ->where('rate_plan_id', $ratePlanId)
            ->get()
            ->map(static fn (RatePlanArrivalWeekday $row): Weekday => $row->weekday)
            ->sortBy(static fn (Weekday $day): int => $day->isoNumber())
            ->values();

        if ($allowedDays->isNotEmpty() && ! $allowedDays->contains(Weekday::forDate($arrival))) {
            $violations[] = (string) __('Arrival on :day is not allowed. Allowed days: :days.', [
                'day' => Weekday::forDate($arrival)->label(),
                'days' => $allowedDays->map(static fn (Weekday $day): string => $day->label())->implode(', '),
            ]);
        }

        $arrivalRate = $rates->get($arrival->toDateString());

        if ($arrivalRate?->closed_to_arrival) {
            $violations[] = (string) __('Closed to arrival on :date.', ['date' => $arrival->format('d M Y')]);
        }

        if ($arrivalRate?->min_stay !== null && $nights < $arrivalRate->min_stay) {
            $violations[] = trans_choice('Min stay :count night.|Min stay :count nights.', $arrivalRate->min_stay);
        }

        if ($arrivalRate?->max_stay !== null && $nights > $arrivalRate->max_stay) {
            $violations[] = trans_choice('Max stay :count night.|Max stay :count nights.', $arrivalRate->max_stay);
        }

        if ($rates->get($departure->toDateString())?->closed_to_departure) {
            $violations[] = (string) __('Closed to departure on :date.', ['date' => $departure->format('d M Y')]);
        }

        return $violations;
    }
}
