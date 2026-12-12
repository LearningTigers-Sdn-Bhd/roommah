<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\ReservationConfirmationLetter;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves or resets per-reservation confirmation letter text and visibility switches.
 */
final class SaveConfirmationLetter
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function save(User $actor, Property $property, Reservation $reservation, array $attributes): ReservationConfirmationLetter
    {
        return DB::transaction(function () use ($actor, $property, $reservation, $attributes): ReservationConfirmationLetter {
            $locale = (string) ($attributes['locale'] ?? 'en');
            $letter = ReservationConfirmationLetter::query()
                ->where('property_id', $property->id)
                ->where('reservation_id', $reservation->id)
                ->where('locale', $locale)
                ->lockForUpdate()
                ->first();

            if ($letter === null) {
                $letter = new ReservationConfirmationLetter;
                $letter->property_id = $property->id;
                $letter->reservation_id = $reservation->id;
                $letter->locale = $locale;
            }

            $letter->fill($attributes);
            $letter->updated_by = $actor->id;
            $letter->save();

            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.confirmation_letter_updated')
                ->withProperties(['property_id' => $property->id, 'locale' => $locale])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Confirmation letter updated');

            return $letter;
        });
    }

    public function reset(User $actor, Property $property, Reservation $reservation, string $locale = 'en'): void
    {
        DB::transaction(function () use ($actor, $property, $reservation, $locale): void {
            ReservationConfirmationLetter::query()
                ->where('property_id', $property->id)
                ->where('reservation_id', $reservation->id)
                ->where('locale', $locale)
                ->delete();

            activity()
                ->performedOn($reservation)
                ->causedBy($actor)
                ->event('reservation.confirmation_letter_reset')
                ->withProperties(['property_id' => $property->id, 'locale' => $locale])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Confirmation letter reset to template');
        });
    }
}
