<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum ConfirmationLetterTitle: string
{
    case ConfirmationLetter = 'confirmation_letter';
    case BookingConfirmation = 'booking_confirmation';
    case ReservationConfirmation = 'reservation_confirmation';

    public function label(): string
    {
        return match ($this) {
            self::ConfirmationLetter => __('Confirmation letter'),
            self::BookingConfirmation => __('Booking confirmation'),
            self::ReservationConfirmation => __('Reservation confirmation'),
        };
    }
}
