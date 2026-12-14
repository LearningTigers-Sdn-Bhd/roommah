<?php

declare(strict_types=1);

namespace App\Services\Commissions;

use App\Models\Channels\ChannelBookingRevision;
use App\Models\Reservations\Reservation;

final class ChannelManagerCommission
{
    public function appliesTo(Reservation $reservation): bool
    {
        return ChannelBookingRevision::query()
            ->join('channel_properties', 'channel_properties.id', '=', 'channel_booking_revisions.channel_property_id')
            ->where('channel_properties.property_id', $reservation->property_id)
            ->where('channel_booking_revisions.reservation_id', $reservation->id)
            ->exists();
    }
}
