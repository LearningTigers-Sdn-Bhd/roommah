<?php

declare(strict_types=1);

namespace App\Services\Rooms;

use App\Enums\Rooms\SellUnit;
use App\Models\Rooms\Room;
use App\Models\Rooms\RoomType;

/**
 * The guards that stop a room taking another room type. Read only.
 *
 * A room that has any bed, archived ones included, cannot move into a type sold by room. The
 * guard for stays assigned on or after the business date needs reservations and arrives with them.
 */
final class RoomTypeChangeGuard
{
    /**
     * The message that stops the room taking the room type, or null when it may. With `$nextStep`
     * it adds what to do next, for the form that has the space.
     */
    public function refusal(Room $room, RoomType $roomType, bool $nextStep = false): ?string
    {
        if ($room->room_type_id === $roomType->id) {
            return null;
        }

        if ($roomType->sell_unit !== SellUnit::Room || ! $room->beds()->exists()) {
            return null;
        }

        $message = __('Room :number has beds.', ['number' => $room->number]);

        return $nextStep ? $message.' '.__('Choose a room type that sells beds.') : $message;
    }
}
