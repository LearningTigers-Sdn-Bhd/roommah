<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Rates\PricingBasis;
use App\Exceptions\ActionRefused;
use App\Models\Rates\Rate;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * @phpstan-type Day array{amount: string|null, hours?: list<array{hours: int, amount: string}>, occupancy: list<array{adults: int, amount: string}>}
 * @phpstan-type Restrictions array{min_stay?: int|null, max_stay?: int|null, closed_to_arrival?: bool, closed_to_departure?: bool, stop_sell?: bool}
 * @phpstan-type Row array{room_type_id: int, date: string, amount: string|null, min_stay: int|null, max_stay: int|null, closed_to_arrival: bool, closed_to_departure: bool, stop_sell: bool}
 */
final class DailyRateChanges
{
    /**
     * @param  list<array{room_type_id: int, days: array<int, Day>}>  $roomTypes
     * @param  Collection<int, RoomType>  $linkedRooms
     * @param  Collection<string, Rate>  $existing
     * @param  Restrictions  $columns
     * @return array{list<Row>, array<string,list<array{adults: int, amount: string}>>, array<string,list<array{hours: int, amount: string}>>, Restrictions}
     */
    public function build(RatePlan $plan, array $roomTypes, Collection $linkedRooms, Collection $existing, CarbonImmutable $first, CarbonImmutable $last, array $columns): array
    {
        $rows = $occupancy = $hours = $changed = [];
        foreach ($roomTypes as $input) {
            /** @var RoomType $room */
            $room = $linkedRooms->get($input['room_type_id']);
            for ($date = $first; $date->lte($last); $date = $date->addDay()) {
                $day = $input['days'][$date->dayOfWeekIso] ?? [];
                $amount = $day['amount'] ?? null;
                $dayHours = $day['hours'] ?? [];
                $dayOccupancy = $day['occupancy'] ?? [];
                $this->assertDayPayload($plan, $room, $plan->pricing_basis === PricingBasis::DayUse, $amount, $dayHours, $dayOccupancy);
                if ($amount === null && $dayHours === [] && $columns === []) {
                    continue;
                }
                $key = $room->id.'|'.$date->toDateString();
                $current = $existing->get($key);
                $row = $this->row($room, $date, $current, $amount, $columns);
                foreach ($columns as $column => $value) {
                    if (($current?->getAttribute($column) ?? (is_bool($value) ? false : null)) !== $value) {
                        $changed[$column] = $value;
                    }
                }
                $rows[] = $row;
                if ($amount !== null) {
                    $occupancy[$key] = array_map(fn (array $price): array => ['adults' => $price['adults'], 'amount' => $this->normalizeMoney($price['amount'])], $dayOccupancy);
                }
                if ($dayHours !== []) {
                    $hours[$key] = array_map(fn (array $price): array => ['hours' => $price['hours'], 'amount' => $this->normalizeMoney($price['amount'])], $dayHours);
                }
            }
        }

        return [$rows, $occupancy, $hours, array_intersect_key($columns, $changed)];
    }

    /**
     * @param  Restrictions  $columns
     * @return Row
     */
    private function row(RoomType $room, CarbonImmutable $date, ?Rate $current, ?string $amount, array $columns): array
    {
        $row = array_merge([
            'room_type_id' => $room->id,
            'date' => $date->toDateString(),
            'amount' => $amount === null ? $current?->amount : $this->normalizeMoney($amount),
            'min_stay' => $current?->min_stay,
            'max_stay' => $current?->max_stay,
            'closed_to_arrival' => $current->closed_to_arrival ?? false,
            'closed_to_departure' => $current->closed_to_departure ?? false,
            'stop_sell' => $current->stop_sell ?? false,
        ], $columns);

        if ($row['min_stay'] !== null && $row['max_stay'] !== null && $row['max_stay'] < $row['min_stay']) {
            throw ActionRefused::because(__('Max stay cannot be below min stay on :date.', ['date' => $date->toDateString()]), 'invalid_stay_limits');
        }

        return $row;
    }

    /**
     * @param  list<array{hours: int, amount: string}>  $dayHours
     * @param  list<array{adults: int, amount: string}>  $dayOccupancy
     */
    private function assertDayPayload(
        RatePlan $plan,
        RoomType $roomType,
        bool $isDayUse,
        ?string $amount,
        array $dayHours,
        array $dayOccupancy,
    ): void {
        if ($isDayUse) {
            if ($amount !== null || $dayOccupancy !== []) {
                throw ActionRefused::because(__('Day use plans take hour prices, not nightly amounts.'), 'day_use_amount_not_allowed');
            }

            foreach ($dayHours as $price) {
                if ($price['hours'] < ($plan->day_use_min_hours ?? 1) || $price['hours'] > ($plan->day_use_max_hours ?? 24)) {
                    throw ActionRefused::because(__('Hour count is outside the Day use plan range.'), 'invalid_hour_count');
                }
            }

            return;
        }

        if ($dayHours !== []) {
            throw ActionRefused::because(__('Only Day use plans take hour prices.'), 'hours_not_allowed');
        }

        if ($amount !== null && $plan->parent_rate_plan_id !== null) {
            throw ActionRefused::because(
                __('Derived rate plans follow their parent price. Edit restrictions only.'),
                'derived_plan_price_readonly',
            );
        }

        foreach ($dayOccupancy as $price) {
            if ($price['adults'] < 1 || $price['adults'] > $roomType->max_adults) {
                throw ActionRefused::because(__('Occupancy adult count exceeds what the room type sleeps.'), 'invalid_occupancy_adults');
            }
        }
    }

    private function normalizeMoney(string $value): string
    {
        $decimal = BigDecimal::of($value);

        if ($decimal->isNegative()) {
            throw ActionRefused::because(__('Prices cannot be negative.'), 'negative_price');
        }

        return $decimal->toScale(2, RoundingMode::HalfUp)->__toString();
    }
}
