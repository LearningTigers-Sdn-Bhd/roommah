<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\BookingEngine\NearbyPlace;
use Illuminate\Support\Facades\DB;

final class ApproveNearbyPlace
{
    /** Returns false when the place cannot move to Approved from its status. */
    public function __invoke(NearbyPlace $place): bool
    {
        return DB::transaction(function () use ($place): bool {
            $place = NearbyPlace::query()->lockForUpdate()->findOrFail($place->id);

            if (! $place->status->canTransitionTo(NearbyPlaceStatus::Approved)) {
                return false;
            }

            $place->update(['status' => NearbyPlaceStatus::Approved]);
            activity()->performedOn($place)->log('nearby-place.approved');

            return true;
        });
    }
}
