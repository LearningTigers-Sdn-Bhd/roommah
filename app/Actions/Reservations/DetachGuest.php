<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Exceptions\ActionRefused;
use App\Models\Guests\Guest;
use App\Models\Platform\Activity;
use App\Models\Reservations\ReservationUnit;
use App\Models\Reservations\UnitGuest;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Detaches a guest from an open unit (Confirmed or CheckedIn), promoting the next guest to primary if needed.
 */
final class DetachGuest
{
    public function __invoke(User $actor, ReservationUnit $unit, Guest $guest): void
    {
        DB::transaction(function () use ($actor, $unit, $guest): void {
            $locked = ReservationUnit::query()->where('property_id', $unit->property_id)->lockForUpdate()->findOrFail($unit->id);

            if (! in_array($locked->status, [UnitStatus::Confirmed, UnitStatus::CheckedIn], true)) {
                throw ActionRefused::because('This unit is closed, so its guests cannot change.', 'unit_not_open');
            }

            $link = $locked->guests()->where('guest_id', $guest->id)->first();

            if (! $link instanceof UnitGuest) {
                throw ActionRefused::because('This guest is not assigned to the unit.', 'guest_not_attached', 404);
            }

            $wasPrimary = $link->is_primary;
            $link->delete();

            if ($wasPrimary) {
                $next = $locked->guests()->orderBy('id')->first();

                if ($next instanceof UnitGuest) {
                    $next->forceFill(['is_primary' => true])->save();
                }
            }

            activity()
                ->performedOn($locked->reservation)
                ->causedBy($actor)
                ->event('reservation.guest_detached')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'reservation_unit_id' => $locked->id,
                    'guest_id' => $guest->id,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Guest detached from unit');
        });
    }
}
