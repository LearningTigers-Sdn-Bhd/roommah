<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

/**
 * One room or bed a guest chose for a hold or a price.
 */
final readonly class NewBookingHoldLineData
{
    /**
     * @param  list<int>  $childAges
     */
    public function __construct(
        public int $roomTypeId,
        public int $ratePlanId,
        public int $adults,
        public array $childAges = [],
    ) {}
}
