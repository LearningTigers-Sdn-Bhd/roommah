<?php

declare(strict_types=1);

namespace App\Data\BookingEngine;

use App\Models\Reservations\Reservation;

/**
 * The booking a paid hold became, or the refusal that rolled it back.
 */
final readonly class ConfirmBookingHoldResult
{
    public const string REFUSAL_NOT_PAID = 'hold_not_paid';

    public const string REFUSAL_NO_SOURCE = 'booking_source_missing';

    public const string REFUSAL_NO_METHOD = 'online_payment_method_missing';

    private function __construct(
        public ?Reservation $reservation,
        public ?string $refusal,
    ) {}

    public static function confirmed(Reservation $reservation): self
    {
        return new self($reservation, null);
    }

    public static function refused(string $refusal): self
    {
        return new self(null, $refusal);
    }
}
