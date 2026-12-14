<?php

declare(strict_types=1);

namespace App\Actions\SelfCheckIn;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Reservations\ReservationUnit;
use App\Models\SelfCheckIn\BookingPreCheckInToken;
use App\Services\SelfCheckIn\StayAccess;
use Illuminate\Support\Facades\DB;

final class RevokeStayAccess
{
    public function __construct(private readonly StayAccess $access) {}

    public function __invoke(Property $property, int $reservationId, int $unitId): void
    {
        DB::transaction(function () use ($property, $reservationId, $unitId): void {
            $stay = ReservationUnit::query()->where('property_id', $property->id)->where('reservation_id', $reservationId)
                ->lockForUpdate()->findOrFail($unitId);

            if (! $this->access->enabled($property)) {
                throw ActionRefused::because(__('Self check-in is not available at this property.'), 'self_check_in_unavailable', status: 404);
            }

            if (BookingPreCheckInToken::query()->forStay($stay)->unrevoked()->update(['revoked_at' => now()]) > 0) {
                activity()->performedOn($stay)->event('self-check-in.access-revoked')
                    ->tap(static function (Activity $activity) use ($property): void {
                        $activity->property_id = $property->id;
                    })->log('Self check-in access revoked');
            }
        });
    }
}
