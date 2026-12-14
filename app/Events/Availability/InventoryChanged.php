<?php

declare(strict_types=1);

namespace App\Events\Availability;

/**
 * Saleable inventory of one room type changed for a range of property-local nights, both ends included. Dispatched
 * inside the writing transaction so the channel outbox row commits or rolls back with the change. Phase 16 fires it for
 * hold creation, expiry and cancellation too.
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
