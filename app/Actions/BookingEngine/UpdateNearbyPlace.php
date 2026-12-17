<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Exceptions\ActionRefused;
use App\Models\BookingEngine\NearbyPlace;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

final class UpdateNearbyPlace
{
    /**
     * A new name alone keeps the fingerprint, so adding the same place again still finds this one.
     * A new spot gets a new fingerprint.
     *
     * @param  array{name: string, latitude?: string, longitude?: string, google_maps_url?: string}  $input
     */
    public function __invoke(NearbyPlace $place, array $input): void
    {
        try {
            DB::transaction(function () use ($place, $input): void {
                $place = NearbyPlace::query()->lockForUpdate()->findOrFail($place->id);
                $place->fill($input);

                if ($this->spot($place->latitude, $place->longitude) !== $this->spot((string) $place->getOriginal('latitude'), (string) $place->getOriginal('longitude'))) {
                    $place->fingerprint = AddNearbyPlace::fingerprint($place->name, $place->latitude, $place->longitude);
                }

                $changes = $place->getDirty();

                if ($changes === []) {
                    return;
                }

                $old = array_intersect_key($place->getOriginal(), $changes);
                $place->save();
                activity()->performedOn($place)->withProperties(['old' => $old, 'new' => $changes])->log('nearby-place.updated');
            });
        } catch (UniqueConstraintViolationException) {
            throw ActionRefused::because(__('Another place already has this name at this spot.'), 'nearby_place_duplicate');
        }
    }

    private function spot(string $latitude, string $longitude): string
    {
        return number_format((float) $latitude, 7, '.', '').'|'.number_format((float) $longitude, 7, '.', '');
    }
}
