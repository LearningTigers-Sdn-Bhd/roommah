<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\ReservationStatus;
use App\Enums\Reservations\UnitStatus;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationUnit;
use Illuminate\Support\Facades\DB;

/**
 * Derives and stores Reservation::$status from its locked units.
 */
final class SyncReservationStatus
{
    public function __invoke(Reservation $reservation): bool
    {
        return DB::transaction(function () use ($reservation): bool {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            /** @var list<UnitStatus> $statuses */
            $statuses = ReservationUnit::query()
                ->where('reservation_id', $locked->id)
                ->pluck('status')
                ->all();

            $status = ReservationStatus::fromUnits($statuses);
            $changed = $locked->status !== $status;

            if ($changed) {
                $locked->status = $status;
                $locked->save();
            }

            $reservation->setRawAttributes($locked->getAttributes(), true);

            return $changed;
        });
    }
}
