<?php

declare(strict_types=1);

namespace App\Services\Availability;

use Carbon\CarbonImmutable;

/**
 * Availability breakdown for one room type on one night.
 * `available` never drops below zero; booked above free units is an overbooking.
 */
final readonly class NightAvailability
{
    public int $available;

    public function __construct(
        public CarbonImmutable $date,
        public int $total,
        public int $blocked,
        public int $booked,
        public int $held = 0,
    ) {
        $this->available = max(0, $total - $blocked - $booked - $held);
    }
}
