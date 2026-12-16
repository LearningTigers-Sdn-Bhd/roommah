<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\BookingEngine\NearbyPlace;
use Illuminate\Support\Facades\DB;

final class RejectNearbyPlace
{
    /** Rejects the place and takes it off every property that had it. Returns false when its status cannot change. */
    public function __invoke(NearbyPlace $place): bool
    {
        return DB::transaction(function () use ($place): bool {
            $place = NearbyPlace::query()->lockForUpdate()->findOrFail($place->id);

            if (! $place->status->canTransitionTo(NearbyPlaceStatus::Rejected)) {
                return false;
            }

            $removed = $place->properties()->count();
            $place->properties()->detach();
            $place->update(['status' => NearbyPlaceStatus::Rejected]);

            activity()->performedOn($place)->withProperties(['removed_from_properties' => $removed])->log('nearby-place.rejected');

            return true;
        });
    }
}
