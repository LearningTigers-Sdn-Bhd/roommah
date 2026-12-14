<?php

declare(strict_types=1);

namespace App\Events\Availability;

/**
 * Sellable inventory changed for one room type over a range of property-local nights. Both dates are inclusive nights;
 * for an overnight stay the last night is departure minus one day. It is synchronous so a listener can insert its outbox
 * row inside the originating transaction. Queue network work only after commit.
 */
final readonly class InventoryChanged
{
    public function __construct(
        public int $propertyId,
        public string $firstNight,
        public string $lastNight,
        public int $roomTypeId,
    ) {}
}
