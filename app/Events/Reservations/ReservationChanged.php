<?php

declare(strict_types=1);

namespace App\Events\Reservations;

/**
 * A reservation unit changed the nights it occupies: added, cancelled, moved, or its party changed. Both dates are
 * property-local `Y-m-d` inventory nights and are inclusive; a move sends both the old and the new range. Dispatched
 * inside the writing transaction, so the channel outbox row commits or rolls back with the change.
 */
final readonly class ReservationChanged
{
    public function __construct(
        public int $propertyId,
        public string $firstNight,
        public string $lastNight,
        public ?int $roomTypeId = null,
        public ?int $ratePlanId = null,
    ) {}
}
