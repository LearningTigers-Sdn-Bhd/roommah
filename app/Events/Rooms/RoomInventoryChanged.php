<?php

declare(strict_types=1);

namespace App\Events\Rooms;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Saleable room, bed or block inventory changed for a room type over an inclusive range of property-local nights.
 * Dispatched synchronously inside the writing transaction so the channel outbox commits or rolls back with it.
 */
final readonly class RoomInventoryChanged
{
    use Dispatchable;

    public function __construct(
        public int $propertyId,
        public string $firstNight,
        public string $lastNight,
        public int $roomTypeId,
    ) {}
}
