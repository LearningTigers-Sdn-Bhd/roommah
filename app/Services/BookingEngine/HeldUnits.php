<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\BookingEngine\BookingHold;
use App\Services\Availability\Contracts\HoldSource;
use Carbon\CarbonImmutable;

/**
 * How many units open holds keep on each night, in one query. One hold line is one room or bed. Availability reads this,
 * so an expired hold stops counting at once without any job running.
 */
final class HeldUnits implements HoldSource
{
    /**
     * @param  list<int>  $roomTypeIds
     * @return array<int, array<string, int>>
     */
    public function heldByNight(
        int $propertyId,
        array $roomTypeIds,
        CarbonImmutable $firstNight,
        CarbonImmutable $lastNight,
    ): array {
        if ($roomTypeIds === []) {
            return [];
        }

        $rows = BookingHold::query()
            ->open()
            ->join('booking_hold_lines', 'booking_hold_lines.booking_hold_id', '=', 'booking_holds.id')
            ->where('booking_holds.property_id', $propertyId)
            ->whereIn('booking_hold_lines.room_type_id', $roomTypeIds)
            ->where('booking_holds.arrival_date', '<=', $lastNight->toDateString())
            ->where('booking_holds.departure_date', '>', $firstNight->toDateString())
            ->groupBy('booking_hold_lines.room_type_id', 'booking_holds.arrival_date', 'booking_holds.departure_date')
            ->selectRaw('booking_hold_lines.room_type_id as room_type_id, booking_holds.arrival_date as arrival, booking_holds.departure_date as departure, count(*) as held')
            ->toBase()
            ->get();
        $held = [];

        foreach ($rows as $row) {
            $from = CarbonImmutable::parse((string) $row->arrival)->max($firstNight);
            $to = CarbonImmutable::parse((string) $row->departure)->subDay()->min($lastNight);

            for ($date = $from; $date->lte($to); $date = $date->addDay()) {
                $key = $date->toDateString();
                $held[(int) $row->room_type_id][$key] = ($held[(int) $row->room_type_id][$key] ?? 0) + (int) $row->held;
            }
        }

        return $held;
    }
}
