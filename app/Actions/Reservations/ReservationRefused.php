<?php

declare(strict_types=1);

namespace App\Actions\Reservations;

use RuntimeException;

/**
 * Thrown inside a reservation write transaction to roll back cleanly on an expected refusal.
 */
final class ReservationRefused extends RuntimeException
{
    public function __construct(public readonly ReservationResult $result)
    {
        parent::__construct((string) $result->refusal);
    }
}
