<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\StayView;

use App\Enums\Rooms\SellUnit;

/**
 * Computes per-night inventory, blocked, sold, free, and occupancy percentage across
 * private rooms, shared dorm beds, and total units with zero additional database queries.
 */
final class StayViewOccupancy
{
    /**
     * @param  list<string>  $dates
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $stays
     * @param  list<array<string, mixed>>  $blocks
     * @return array{
     *     total: list<array{date: string, inventory: int, blocked: int, available: int, sold: int, free: int, occupancy_percent: float|null}>,
     *     private_rooms: list<array{date: string, inventory: int, blocked: int, available: int, sold: int, free: int, occupancy_percent: float|null}>,
     *     shared_dorms: list<array{date: string, inventory: int, blocked: int, available: int, sold: int, free: int, occupancy_percent: float|null}>,
     * }
     */
    public function calculate(array $dates, array $rows, array $stays, array $blocks): array
    {
        $privateRows = array_values(array_filter($rows, static fn (array $r): bool => $r['sell_unit'] === SellUnit::Room->value));
        $dormRows = array_values(array_filter($rows, static fn (array $r): bool => $r['sell_unit'] === SellUnit::Bed->value));

        $privateInv = count($privateRows);
        $dormInv = count($dormRows);
        $totalInv = $privateInv + $dormInv;

        $privateRoomIds = array_flip(array_column($privateRows, 'room_id'));
        $dormBedsByRoom = [];
        foreach ($dormRows as $row) {
            $dormBedsByRoom[$row['room_id']][] = $row['bed_id'];
        }

        $totalSeries = [];
        $privateSeries = [];
        $dormSeries = [];

        foreach ($dates as $date) {
            $blockedPrivate = [];
            $blockedDormBeds = [];

            foreach ($blocks as $block) {
                if ($block['starts_on'] > $date || $block['ends_on'] < $date) {
                    continue;
                }

                if ($block['bed_id'] !== null) {
                    $blockedDormBeds[$block['bed_id']] = true;
                } elseif (isset($privateRoomIds[$block['room_id']])) {
                    $blockedPrivate[$block['room_id']] = true;
                } elseif (isset($dormBedsByRoom[$block['room_id']])) {
                    foreach ($dormBedsByRoom[$block['room_id']] as $bedId) {
                        $blockedDormBeds[$bedId] = true;
                    }
                }
            }

            $soldPrivate = 0;
            $soldDorm = 0;

            foreach ($stays as $stay) {
                foreach ($stay['segments'] as $segment) {
                    if ($segment['first_night'] <= $date && $segment['last_night'] >= $date) {
                        if ($stay['sell_unit'] === SellUnit::Bed->value) {
                            $soldDorm++;
                        } else {
                            $soldPrivate++;
                        }

                        break;
                    }
                }
            }

            $pBlocked = count($blockedPrivate);
            $dBlocked = count($blockedDormBeds);

            $privateSeries[] = $this->dayMetrics($date, $privateInv, $pBlocked, $soldPrivate);
            $dormSeries[] = $this->dayMetrics($date, $dormInv, $dBlocked, $soldDorm);
            $totalSeries[] = $this->dayMetrics($date, $totalInv, $pBlocked + $dBlocked, $soldPrivate + $soldDorm);
        }

        return [
            'total' => $totalSeries,
            'private_rooms' => $privateSeries,
            'shared_dorms' => $dormSeries,
        ];
    }

    /**
     * @return array{date: string, inventory: int, blocked: int, available: int, sold: int, free: int, occupancy_percent: float|null}
     */
    private function dayMetrics(string $date, int $inventory, int $blocked, int $sold): array
    {
        $available = max(0, $inventory - $blocked);
        $free = max(0, $available - $sold);
        $percent = $available > 0 ? round(($sold / $available) * 100, 1) : null;

        return [
            'date' => $date,
            'inventory' => $inventory,
            'blocked' => $blocked,
            'available' => $available,
            'sold' => $sold,
            'free' => $free,
            'occupancy_percent' => $percent,
        ];
    }
}
