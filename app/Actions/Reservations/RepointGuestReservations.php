<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use App\Models\Guests\Guest;
use App\Models\Reservations\Reservation;
use App\Models\Reservations\UnitGuest;
use Illuminate\Support\Facades\DB;

/**
 * Repoints a merged guest's reservations and unit-guest rows to the survivor within the same property.
 */
final class RepointGuestReservations
{
    /**
     * @return array{reservations: int, unit_guests: int, duplicates_removed: int}
     */
    public function __invoke(Guest $survivor, Guest $merged): array
    {
        return DB::transaction(function () use ($survivor, $merged): array {
            $reservations = Reservation::query()
                ->where('property_id', $survivor->property_id)
                ->where('booker_guest_id', $merged->id)
                ->update(['booker_guest_id' => $survivor->id]);

            $sharedUnitIds = UnitGuest::query()
                ->where('guest_id', $survivor->id)
                ->whereIn('reservation_unit_id', UnitGuest::query()->select('reservation_unit_id')->where('guest_id', $merged->id))
                ->pluck('reservation_unit_id')
                ->all();

            $primaryUnitIds = UnitGuest::query()
                ->where('guest_id', $merged->id)
                ->where('is_primary', true)
                ->whereIn('reservation_unit_id', $sharedUnitIds)
                ->pluck('reservation_unit_id')
                ->all();

            $duplicates = UnitGuest::query()
                ->where('guest_id', $merged->id)
                ->whereIn('reservation_unit_id', $sharedUnitIds)
                ->delete();

            if ($primaryUnitIds !== []) {
                UnitGuest::query()
                    ->where('guest_id', $survivor->id)
                    ->whereIn('reservation_unit_id', $primaryUnitIds)
                    ->update(['is_primary' => true]);
            }

            $unitGuests = UnitGuest::query()
                ->where('guest_id', $merged->id)
                ->update(['guest_id' => $survivor->id]);

            return [
                'reservations' => $reservations,
                'unit_guests' => $unitGuests,
                'duplicates_removed' => $duplicates,
            ];
        });
    }
}
