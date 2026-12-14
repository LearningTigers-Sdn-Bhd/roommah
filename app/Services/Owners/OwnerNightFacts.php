<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\OwnerNightState;
use App\Models\Owners\RoomOwnerContract;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriodImmutable;

/**
 * Reads the nights and blocks of one owner for a range in three queries, however many rooms the owner has. It selects
 * dates and amounts only: no guest, reservation code or note.
 */
final class OwnerNightFacts
{
    public function forRange(UnitOwnerScope $scope, CarbonImmutable $from, CarbonImmutable $to, bool $withAmounts = false): OwnerRangeFacts
    {
        $first = $from->toDateString();
        $last = $to->toDateString();
        $windows = [];

        foreach ($scope->contracts() as $contract) {
            $windows[$contract->room_id][] = $this->window($contract);
        }

        $booked = [];
        $nights = $scope->nights()
            ->whereBetween('unit_nights.date', [$first, $last])
            ->get($withAmounts ? ['unit_nights.room_id', 'unit_nights.date', 'unit_nights.amount'] : ['unit_nights.room_id', 'unit_nights.date']);

        foreach ($nights as $night) {
            $booked[(int) $night->room_id][(string) $night->date] = $withAmounts ? (string) $night->amount : null;
        }

        return new OwnerRangeFacts($booked, $this->blocked($scope, $first, $last), $windows);
    }

    /**
     * @return array{from: string, to: string|null}
     */
    private function window(RoomOwnerContract $contract): array
    {
        return ['from' => $contract->starts_on->toDateString(), 'to' => $contract->ends_on?->toDateString()];
    }

    /**
     * @return array<int, array<string, OwnerNightState>>
     */
    private function blocked(UnitOwnerScope $scope, string $first, string $last): array
    {
        $rows = $scope->blocks()
            ->where('room_blocks.starts_on', '<=', $last)
            ->where('room_blocks.ends_on', '>=', $first)
            ->distinct()
            ->get(['room_blocks.room_id', 'room_blocks.starts_on', 'room_blocks.ends_on', 'room_blocks.reason']);
        $blocked = [];

        foreach ($rows as $row) {
            $state = $row->reason === 'owner_use' ? OwnerNightState::OwnerStay : OwnerNightState::Blocked;

            foreach (CarbonPeriodImmutable::create(max($first, (string) $row->starts_on), min($last, (string) $row->ends_on)) as $day) {
                $date = $day->toDateString();

                if ($state === OwnerNightState::OwnerStay || ! isset($blocked[(int) $row->room_id][$date])) {
                    $blocked[(int) $row->room_id][$date] = $state;
                }
            }
        }

        return $blocked;
    }
}
