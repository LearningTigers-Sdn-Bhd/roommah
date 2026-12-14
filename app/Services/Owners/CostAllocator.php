<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\CostAllocation;
use App\Enums\Owners\CostScope;
use App\Enums\Rooms\SellUnit;
use App\Models\Owners\PropertyCost;
use Brick\Math\BigDecimal;
use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Shares the property costs of a month. Reconciles to the sen, in two steps and always over the whole pool:
 *
 *  1. A cost is split across the rooms of its pool by weight (1 each, or booked nights) with the largest remainder
 *     method. Rooms are ordered by ID, so equal remainders always favour the lower ID.
 *  2. A room's part is split across the days of the month: each ownership by the days it held, and the operator by the
 *     days nobody held. Ownerships are ordered by start date, then ID, and the operator comes last.
 *
 * Owner parts plus the operator part are therefore exactly the cost. estatell rounded each ownership line on its own
 * and accepted a drift of a sen. Roommah does not.
 */
final class CostAllocator
{
    private const string OPERATOR = 'operator';

    /**
     * Reads what the split needs in at most five queries, however many owners the property has.
     */
    public function prepare(int $propertyId, CarbonImmutable $month): MonthContext
    {
        $month = $month->startOfMonth();
        $costs = PropertyCost::query()->where('property_id', $propertyId)->appliesToMonth($month)->orderBy('id')->get();

        if ($costs->isEmpty()) {
            return new MonthContext($month, [], [], []);
        }

        $pools = $this->pools($propertyId, array_values($costs->all()));
        $windows = $this->windows($propertyId, $month, array_keys(array_reduce($pools, static fn (array $all, array $pool): array => $all + $pool, [])));
        $nights = $costs->contains('allocation', CostAllocation::ByNights) ? $this->nightsByRoom($propertyId, $month) : [];

        $ownerShares = [];
        $operatorCents = [];
        $costCents = [];

        foreach ($costs as $cost) {
            $total = BigDecimal::of($cost->amount)->toScale(2)->getUnscaledValue();
            $costCents[$cost->id] = $total;
            $operatorCents[$cost->id] = BigInteger::zero();

            if ($pools[$cost->id] === []) {
                $operatorCents[$cost->id] = $total;

                continue;
            }

            foreach ($this->roomParts($cost, $total, $pools[$cost->id], $nights) as $roomId => $roomCents) {
                $this->splitRoom($cost, $roomCents, $windows[$roomId] ?? [], $month, $ownerShares, $operatorCents);
            }
        }

        return new MonthContext($month, $ownerShares, $operatorCents, $costCents);
    }

    /**
     * Step 1: the cost split across the rooms of its pool.
     *
     * @param  array<int, true>  $pool
     * @param  array<int, int>  $nights
     * @return array<int, BigInteger>
     */
    private function roomParts(PropertyCost $cost, BigInteger $total, array $pool, array $nights): array
    {
        $roomIds = array_keys($pool);
        sort($roomIds);

        $weights = array_fill_keys($roomIds, 1);

        if ($cost->allocation === CostAllocation::ByNights) {
            $booked = [];
            foreach ($roomIds as $roomId) {
                $booked[$roomId] = $nights[$roomId] ?? 0;
            }

            // Without a single booked night in the pool the cost falls back to equal parts.
            $weights = array_sum($booked) > 0 ? $booked : $weights;
        }

        /** @var array<int, BigInteger> */
        return LargestRemainder::split($total, $weights);
    }

    /**
     * Step 2: one room's part split across the ownerships of the month and the operator's days.
     *
     * @param  list<array{id: int, days: int}>  $windows  Ownerships of the room in the month, in order.
     * @param  array<int, list<CostShare>>  $ownerShares
     * @param  array<int, BigInteger>  $operatorCents
     */
    private function splitRoom(PropertyCost $cost, BigInteger $roomCents, array $windows, CarbonImmutable $month, array &$ownerShares, array &$operatorCents): void
    {
        $weights = [];
        foreach ($windows as $window) {
            $weights[$window['id']] = $window['days'];
        }

        $operatorDays = $month->daysInMonth - array_sum($weights);

        if ($operatorDays > 0) {
            $weights[self::OPERATOR] = $operatorDays;
        }

        foreach (LargestRemainder::split($roomCents, $weights) as $key => $cents) {
            if ($key === self::OPERATOR) {
                $operatorCents[$cost->id] = $operatorCents[$cost->id]->plus($cents);

                continue;
            }

            $ownerShares[(int) $key][] = new CostShare($cost->id, $cost->name, $cost->category, $cents);
        }
    }

    /**
     * The rooms that carry each cost. All units means every active room sold as a whole room. Chosen units means the
     * rooms picked, if they are still sold as a whole room.
     *
     * @param  list<PropertyCost>  $costs
     * @return array<int, array<int, true>>
     */
    private function pools(int $propertyId, array $costs): array
    {
        $sellsAsRoom = DB::table('rooms')
            ->join('room_types', 'room_types.id', '=', 'rooms.room_type_id')
            ->where('rooms.property_id', $propertyId)
            ->where('room_types.sell_unit', SellUnit::Room->value);

        $allUnits = [];
        if (array_filter($costs, static fn (PropertyCost $cost): bool => $cost->scope === CostScope::AllUnits) !== []) {
            $allUnits = array_fill_keys((clone $sellsAsRoom)->whereNull('rooms.archived_at')->pluck('rooms.id')->map(intval(...))->all(), true);
        }

        $chosenIds = array_map(
            static fn (PropertyCost $cost): int => $cost->id,
            array_filter($costs, static fn (PropertyCost $cost): bool => $cost->scope === CostScope::ChosenUnits),
        );
        $chosen = [];
        if ($chosenIds !== []) {
            $rows = DB::table('property_cost_rooms')
                ->where('property_cost_rooms.property_id', $propertyId)
                ->whereIntegerInRaw('property_cost_rooms.property_cost_id', array_values($chosenIds))
                ->whereIn('property_cost_rooms.room_id', (clone $sellsAsRoom)->select('rooms.id'))
                ->get(['property_cost_id', 'room_id']);

            foreach ($rows as $row) {
                $chosen[(int) $row->property_cost_id][(int) $row->room_id] = true;
            }
        }

        $pools = [];
        foreach ($costs as $cost) {
            $pools[$cost->id] = $cost->scope === CostScope::AllUnits ? $allUnits : ($chosen[$cost->id] ?? []);
        }

        return $pools;
    }

    /**
     * Every ownership of the property that touches the month, grouped by room, with the days it held in the month.
     * Ownerships of any owner count, because the days nobody held belong to the operator.
     *
     * @param  list<int>  $roomIds
     * @return array<int, list<array{id: int, days: int}>>
     */
    private function windows(int $propertyId, CarbonImmutable $month, array $roomIds): array
    {
        if ($roomIds === []) {
            return [];
        }

        $first = $month->toDateString();
        $last = $month->endOfMonth()->toDateString();

        $rows = DB::table('room_owner_contracts')
            ->where('property_id', $propertyId)
            ->whereIntegerInRaw('room_id', $roomIds)
            ->where('starts_on', '<=', $last)
            ->where(fn ($ends) => $ends->whereNull('ends_on')->orWhere('ends_on', '>=', $first))
            ->orderBy('room_id')->orderBy('starts_on')->orderBy('id')
            ->get(['id', 'room_id', 'starts_on', 'ends_on']);

        $windows = [];
        foreach ($rows as $row) {
            $from = max($month, CarbonImmutable::parse((string) $row->starts_on)->startOfDay());
            $to = $row->ends_on === null ? $month->endOfMonth()->startOfDay() : min($month->endOfMonth()->startOfDay(), CarbonImmutable::parse((string) $row->ends_on)->startOfDay());
            $windows[(int) $row->room_id][] = ['id' => (int) $row->id, 'days' => (int) $from->diffInDays($to) + 1];
        }

        return $windows;
    }

    /**
     * Booked nights of every room in the month, for any owner or none.
     *
     * @return array<int, int>
     */
    private function nightsByRoom(int $propertyId, CarbonImmutable $month): array
    {
        $rows = DB::table('unit_nights')
            ->join('reservation_units', 'reservation_units.id', '=', 'unit_nights.reservation_unit_id')
            ->where('reservation_units.property_id', $propertyId)
            ->whereIn('reservation_units.status', OwnerNightStatuses::VISIBLE)
            ->whereNotNull('unit_nights.room_id')
            ->whereBetween('unit_nights.date', [$month->toDateString(), $month->endOfMonth()->toDateString()])
            ->groupBy('unit_nights.room_id')
            ->selectRaw('unit_nights.room_id as room_id, count(*) as nights')
            ->get();

        $nights = [];
        foreach ($rows as $row) {
            $nights[(int) $row->room_id] = (int) $row->nights;
        }

        return $nights;
    }
}
