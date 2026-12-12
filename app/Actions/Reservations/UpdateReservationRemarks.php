<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Enums\Reservations\RemarkKind;
use App\Enums\Reservations\ReservationStatus;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationRemark;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Updates property-scoped categorized remarks on an open reservation.
 */
final class UpdateReservationRemarks
{
    /**
     * @param  array<string, string|null>  $remarks  Keyed by RemarkKind value
     */
    public function __invoke(User $actor, Reservation $reservation, array $remarks): void
    {
        DB::transaction(function () use ($actor, $reservation, $remarks): void {
            $locked = Reservation::query()->where('property_id', $reservation->property_id)->lockForUpdate()->findOrFail($reservation->id);

            if (in_array($locked->status, [ReservationStatus::Cancelled, ReservationStatus::Completed], true)) {
                throw ActionRefused::because('This reservation is closed, so remarks cannot change.', 'reservation_closed');
            }

            foreach ($remarks as $kindValue => $body) {
                $kind = RemarkKind::from($kindValue);
                $trimmed = trim((string) $body);

                if ($trimmed === '') {
                    ReservationRemark::query()
                        ->where('property_id', $locked->property_id)
                        ->where('reservation_id', $locked->id)
                        ->where('kind', $kind->value)
                        ->delete();

                    continue;
                }

                $existing = ReservationRemark::query()
                    ->where('property_id', $locked->property_id)
                    ->where('reservation_id', $locked->id)
                    ->where('kind', $kind->value)
                    ->first();

                if ($existing !== null) {
                    $existing->body = $trimmed;
                    $existing->save();
                } else {
                    $remark = new ReservationRemark(['kind' => $kind, 'body' => $trimmed]);
                    $remark->property_id = $locked->property_id;
                    $remark->reservation_id = $locked->id;
                    $remark->save();
                }
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('reservation.remarks_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'kinds' => array_keys($remarks),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Reservation remarks updated');
        });
    }
}
