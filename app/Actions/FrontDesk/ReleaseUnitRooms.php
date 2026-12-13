<?php

declare(strict_types=1);

namespace App\Actions\FrontDesk;

use App\Models\Reservations\ReservationUnit;

/**
 * Releases room/bed assignments on cancellation or no-show while preserving historical nights and prices.
 */
final class ReleaseUnitRooms
{
    /**
     * @return array{room_ids: list<int>, bed_ids: list<int>}
     */
    public function __invoke(ReservationUnit $unit): array
    {
        $dayUse = $unit->dayUse()->first();

        if ($dayUse !== null) {
            $dayUse->released_at = now();
            $dayUse->save();

            return ['room_ids' => $dayUse->room_id === null ? [] : [$dayUse->room_id], 'bed_ids' => []];
        }

        $nights = $unit->nights()
            ->where(static fn ($q) => $q->whereNotNull('room_id')->orWhereNotNull('bed_id'))
            ->get(['room_id', 'bed_id']);

        $released = [
            'room_ids' => array_values($nights->pluck('room_id')->filter()->unique()->values()->map(intval(...))->all()),
            'bed_ids' => array_values($nights->pluck('bed_id')->filter()->unique()->values()->map(intval(...))->all()),
        ];

        $unit->nights()->update(['room_id' => null, 'bed_id' => null]);

        return $released;
    }
}
