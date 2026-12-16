<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Models\BookingEngine\NearbyPlace;
use Illuminate\Support\Facades\DB;

final class RenameNearbyPlace
{
    /** The fingerprint stays, so adding the same place again still finds this one. */
    public function __invoke(NearbyPlace $place, string $name): void
    {
        DB::transaction(function () use ($place, $name): void {
            $place = NearbyPlace::query()->lockForUpdate()->findOrFail($place->id);

            if ($place->name === $name) {
                return;
            }

            $oldName = $place->name;
            $place->update(['name' => $name]);
            activity()->performedOn($place)->withProperties(['old_name' => $oldName, 'name' => $name])->log('nearby-place.renamed');
        });
    }
}
