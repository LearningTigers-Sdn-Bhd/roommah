<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Events\Rates\RatesChanged;
use App\Models\Rates\Rate;
use App\Models\Rates\RateHourPrice;
use App\Models\Rates\RateOccupancyPrice;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;

final class UpsertRates
{
    /**
     * Upsert full daily rate rows for one property + plan in bulk, replacing dependent occupancy/hour rows atomically.
     *
     * @param  list<array{room_type_id: int, date: string, amount: string|null, min_stay: int|null, max_stay: int|null, closed_to_arrival: bool, closed_to_departure: bool, stop_sell: bool}>  $rows
     * @param  array<string, list<array{adults: int, amount: string}>>  $occupancy  Keyed `{room_type_id}|{Y-m-d}`.
     * @param  array<string, list<array{hours: int, amount: string}>>  $hours  Keyed `{room_type_id}|{Y-m-d}`.
     */
    public function __invoke(
        int $propertyId,
        int $ratePlanId,
        array $rows,
        array $occupancy = [],
        array $hours = [],
        ?int $minHours = null,
        ?int $maxHours = null,
        ?Closure $collectEvents = null,
    ): int {
        if ($rows === []) {
            return 0;
        }

        $now = now();

        foreach (array_chunk($rows, 500) as $chunk) {
            Rate::query()->upsert(
                array_map(static fn (array $row): array => $row + [
                    'property_id' => $propertyId,
                    'rate_plan_id' => $ratePlanId,
                    'created_at' => $now,
                    'updated_at' => $now,
                ], $chunk),
                ['property_id', 'rate_plan_id', 'room_type_id', 'date'],
                ['amount', 'min_stay', 'max_stay', 'closed_to_arrival', 'closed_to_departure', 'stop_sell', 'updated_at'],
            );
        }

        if ($occupancy !== [] || $hours !== []) {
            $rateIds = $this->rateIds($propertyId, $ratePlanId, $rows);

            if ($occupancy !== []) {
                $this->replaceOccupancyPrices($rateIds, $occupancy, $now);
            }

            if ($hours !== []) {
                $this->replaceHourPrices($rateIds, $hours, $minHours ?? 1, $maxHours ?? 24, $now);
            }
        }

        $datesByRoomType = [];

        foreach ($rows as $row) {
            $datesByRoomType[$row['room_type_id']][] = $row['date'];
        }

        foreach ($datesByRoomType as $roomTypeId => $dates) {
            $event = new RatesChanged($propertyId, min($dates), max($dates), $roomTypeId, $ratePlanId);

            if ($collectEvents !== null) {
                $collectEvents($event);
            } else {
                event($event);
            }
        }

        return count($rows);
    }

    /**
     * @param  non-empty-list<array{room_type_id: int, date: string}>  $rows
     * @return Collection<string, int>
     */
    private function rateIds(int $propertyId, int $ratePlanId, array $rows): Collection
    {
        $dates = array_column($rows, 'date');
        $rateIds = [];

        $rates = Rate::query()
            ->where('property_id', $propertyId)
            ->where('rate_plan_id', $ratePlanId)
            ->whereIn('room_type_id', array_unique(array_column($rows, 'room_type_id')))
            ->whereBetween('date', [min($dates), max($dates)])
            ->get(['id', 'room_type_id', 'date']);

        foreach ($rates as $rate) {
            $rateIds[$rate->room_type_id.'|'.$rate->date->toDateString()] = $rate->id;
        }

        return new Collection($rateIds);
    }

    /**
     * @param  Collection<string, int>  $rateIds
     * @param  array<string, list<array{adults: int, amount: string}>>  $occupancy
     */
    private function replaceOccupancyPrices(Collection $rateIds, array $occupancy, CarbonImmutable $now): void
    {
        $replaced = [];
        $inserts = [];

        foreach ($occupancy as $key => $prices) {
            $rateId = $rateIds->get($key);

            if ($rateId === null) {
                continue;
            }

            $replaced[] = $rateId;

            foreach ($prices as $price) {
                $inserts[] = [
                    'rate_id' => $rateId,
                    'adults' => $price['adults'],
                    'amount' => $price['amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($replaced, 1000) as $chunk) {
            RateOccupancyPrice::query()->whereIn('rate_id', $chunk)->delete();
        }

        foreach (array_chunk($inserts, 1000) as $chunk) {
            RateOccupancyPrice::query()->upsert($chunk, ['rate_id', 'adults'], ['amount', 'updated_at']);
        }
    }

    /**
     * @param  Collection<string, int>  $rateIds
     * @param  array<string, list<array{hours: int, amount: string}>>  $hours
     */
    private function replaceHourPrices(Collection $rateIds, array $hours, int $minHours, int $maxHours, CarbonImmutable $now): void
    {
        $replaced = [];
        $inserts = [];

        foreach ($hours as $key => $prices) {
            $rateId = $rateIds->get($key);

            if ($rateId === null) {
                continue;
            }

            $replaced[] = $rateId;

            foreach ($prices as $price) {
                $inserts[] = [
                    'rate_id' => $rateId,
                    'hours' => $price['hours'],
                    'amount' => $price['amount'],
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($replaced, 1000) as $chunk) {
            RateHourPrice::query()->whereIn('rate_id', $chunk)->whereBetween('hours', [$minHours, $maxHours])->delete();
        }

        foreach (array_chunk($inserts, 1000) as $chunk) {
            RateHourPrice::query()->upsert($chunk, ['rate_id', 'hours'], ['amount', 'updated_at']);
        }
    }
}
