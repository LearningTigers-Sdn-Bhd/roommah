<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum BookingSummaryTitle: string
{
    case ProformaInvoice = 'proforma_invoice';
    case BookingSummary = 'booking_summary';
    case ReservationSummary = 'reservation_summary';

    public function label(): string
    {
        return match ($this) {
            self::ProformaInvoice => __('Proforma invoice'),
            self::BookingSummary => __('Booking summary'),
            self::ReservationSummary => __('Reservation summary'),
        };
    }
}
