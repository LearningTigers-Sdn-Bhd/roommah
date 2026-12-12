<?php

declare(strict_types=1);

namespace App\Enums\Reservations;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum GuestEmailKey: string
{
    case BookingConfirmation = 'booking_confirmation';
    case BookingSummary = 'booking_summary';

    public function label(): string
    {
        return match ($this) {
            self::BookingConfirmation => __('Booking confirmation'),
            self::BookingSummary => __('Booking summary'),
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::BookingConfirmation => 'Booking confirmation {reference} - {hotel_name}',
            self::BookingSummary => 'Booking summary {reference} - {hotel_name}',
        };
    }

    public function defaultBody(): string
    {
        return match ($this) {
            self::BookingConfirmation => "Dear {guest_name},\n\nThank you for booking with {hotel_name}. Your reservation {reference} for {stay_dates} is confirmed.\n\nWe look forward to welcoming you.",
            self::BookingSummary => "Dear {guest_name},\n\nPlease find attached your booking summary for reservation {reference} ({stay_dates}) at {hotel_name}.\n\nCurrent balance: {balance}.",
        };
    }

    /**
     * @return list<string>
     */
    public function placeholders(): array
    {
        return match ($this) {
            self::BookingConfirmation => ['guest_name', 'hotel_name', 'reference', 'stay_dates'],
            self::BookingSummary => ['guest_name', 'hotel_name', 'reference', 'stay_dates', 'balance'],
        };
    }
}
