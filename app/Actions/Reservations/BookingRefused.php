<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use RuntimeException;

/**
 * Thrown inside CreateBooking's transaction so guests, reservation, units, and picks roll back together.
 */
final class BookingRefused extends RuntimeException
{
    public function __construct(public readonly BookingResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
