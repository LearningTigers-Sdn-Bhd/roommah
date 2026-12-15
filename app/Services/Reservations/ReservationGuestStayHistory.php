<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Enums\Reservations\UnitStatus;
use App\Models\Guests\Guest;
use App\Services\Guests\Contracts\GuestStayHistory;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use stdClass;

final class ReservationGuestStayHistory implements GuestStayHistory
{
    public function paginate(Guest $guest): LengthAwarePaginator
    {
        // Only occupants who checked in stayed here. A booker may have reserved for someone else.
        return DB::table('unit_guests')
            ->join('reservation_units as unit', 'unit.id', '=', 'unit_guests.reservation_unit_id')
            ->join('reservations', 'reservations.id', '=', 'unit.reservation_id')
            ->join('room_types', 'room_types.id', '=', 'unit.room_type_id')
            ->where('unit_guests.guest_id', $guest->id)
            ->where('unit.property_id', $guest->property_id)
            ->where('reservations.property_id', $guest->property_id)
            ->where('room_types.property_id', $guest->property_id)
            ->whereIn('unit.status', [UnitStatus::CheckedIn->value, UnitStatus::CheckedOut->value])
            ->orderByDesc('unit.arrival_date')
            ->orderByDesc('unit.id')
            ->paginate(10, ['unit.id', 'reservations.reference', 'room_types.name', 'unit.arrival_date', 'unit.departure_date', 'unit.status'])
            ->through(static fn (stdClass $row): array => [
                'id' => (int) $row->id,
                'reference' => (string) $row->reference,
                'roomType' => (string) $row->name,
                'arrivalDate' => (string) $row->arrival_date,
                'departureDate' => (string) $row->departure_date,
                'status' => (string) $row->status,
                'statusLabel' => UnitStatus::from((string) $row->status)->label(),
            ]);
    }
}
