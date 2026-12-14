<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Enums\BookingEngine\BookingHoldStatus;
use App\Models\BookingEngine\BookingClient;
use App\Models\BookingEngine\BookingHold;
use App\Models\Property\Property;
use App\Models\Reservations\Reservation;

/**
 * Finds a guest's online booking from its short code and email. The email is the booker's, not the hold's, because the
 * purge empties a confirmed hold's copy after 30 days and a guest can book further ahead than that. A client reaches only
 * the bookings it made.
 */
final class OnlineBookingLookup
{
    public function hold(BookingClient $client, string $token, bool $confirmed = false): ?BookingHold
    {
        $query = BookingHold::query()
            ->with('property.settings')
            ->where('booking_client_id', $client->id)
            ->where('token', $token);

        if ($client->property_id !== null) {
            $query->where('property_id', $client->property_id);
        }

        if ($confirmed) {
            $query->with(['reservation.booker', 'reservation.units.roomType'])
                ->where('status', BookingHoldStatus::Confirmed)
                ->whereNotNull('reservation_id');
        }

        return $query->first();
    }

    public function find(BookingClient $client, Property $property, string $shortCode, string $email): ?BookingHold
    {
        $reservation = Reservation::query()
            ->with('booker')
            ->where('property_id', $property->id)
            ->where('short_code', mb_strtoupper(trim($shortCode)))
            ->first();

        $bookerEmail = mb_strtolower(trim((string) $reservation?->booker?->email));

        if ($bookerEmail === '' || ! hash_equals($bookerEmail, mb_strtolower(trim($email)))) {
            return null;
        }

        return BookingHold::query()
            ->where('booking_client_id', $client->id)
            ->where('property_id', $property->id)
            ->where('reservation_id', $reservation->id)
            ->where('status', BookingHoldStatus::Confirmed)
            ->first();
    }
}
