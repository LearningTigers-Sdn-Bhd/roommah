<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Events\Availability\InventoryChanged;
use App\Models\BookingEngine\BookingHold;

/**
 * Tell the channel sync which rooms a hold took or gave back, because ARI reads availability. The event is synchronous,
 * so a listener can insert its outbox row in the originating transaction.
 */
final class AnnounceBookingHoldRooms
{
    public function __invoke(BookingHold $hold): void
    {
        $roomTypeIds = $hold->lines()->reorder()->distinct()->pluck('room_type_id');

        foreach ($roomTypeIds as $roomTypeId) {
            event(new InventoryChanged(
                propertyId: $hold->property_id,
                firstNight: $hold->arrival_date->toDateString(),
                lastNight: $hold->departure_date->subDay()->toDateString(),
                roomTypeId: (int) $roomTypeId,
            ));
        }
    }
}
