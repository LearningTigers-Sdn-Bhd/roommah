<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

/**
 * One date of the booking calendar. `lowestPrice` is the lowest one-night price before tax, and is null on a closed date
 * or when only package plans sell the date.
 */
final readonly class BookingCalendarDay
{
    public function __construct(
        public string $date,
        public ?string $lowestPrice,
        public bool $closed,
    ) {}
}
