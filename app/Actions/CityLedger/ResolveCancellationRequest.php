<?php

declare(strict_types=1);

namespace App\Actions\CityLedger;

use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Marks a company's cancellation request answered. Staff cancel the units themselves when they agree.
 */
final class ResolveCancellationRequest
{
    public function __invoke(User $actor, Reservation $reservation): bool
    {
        return DB::transaction(function () use ($actor, $reservation): bool {
            $locked = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);

            if ($locked->cancellation_requested_at === null || $locked->cancellation_resolved_at !== null) {
                return false;
            }

            $locked->forceFill(['cancellation_resolved_at' => now()])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('reservation.cancellation_resolved')
                ->withProperties(['property_id' => $locked->property_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Cancellation request answered');

            return true;
        });
    }
}
