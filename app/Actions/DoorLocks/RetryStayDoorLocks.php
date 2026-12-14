<?php

declare(strict_types=1);

namespace App\Actions\DoorLocks;

use App\Jobs\DoorLocks\SyncStayPasscodesJob;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;

final class RetryStayDoorLocks
{
    public function __invoke(Property $property, int $reservationId, int $unitId): void
    {
        $unit = ReservationUnit::query()->where('property_id', $property->id)
            ->where('reservation_id', $reservationId)->select('id')->findOrFail($unitId);

        SyncStayPasscodesJob::dispatch($property->id, $unit->id, true)->afterCommit();
    }
}
