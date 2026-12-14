<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\Staff\PermissionEnum;
use App\Models\BookingEngine\BookingHold;
use App\Models\BookingEngine\BookingHoldLine;
use App\Models\Reservations\Reservation;
use App\Notifications\BookingEngine\OnlineBookingConfirmedNotification;
use App\Notifications\BookingEngine\OnlineBookingReceivedNotification;
use App\Services\BookingEngine\BookingManageLink;
use App\Services\Notifications\NotificationRecipients;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\Notification;

/**
 * Email the guest the confirmation with the Manage booking link, and tell the property's reservation staff. Runs after
 * the confirmation transaction commits, once per order.
 */
final class NotifyOnlineBooking
{
    public function __construct(
        private BookingManageLink $manageLink,
        private NotificationRecipients $recipients,
    ) {}

    public function __invoke(BookingHold $hold, Reservation $reservation): void
    {
        $hold->loadMissing(['property.settings', 'lines.roomType']);
        $property = $hold->property;
        $currency = $property->settings->currency;
        $total = $hold->lines->reduce(
            static fn (BigDecimal $sum, BookingHoldLine $line): BigDecimal => $sum->plus((string) $line->amount),
            BigDecimal::zero(),
        );
        $amount = $currency.' '.$total->toScale(2);

        if (filled($hold->guest_email)) {
            Notification::route('mail', (string) $hold->guest_email)->notify(new OnlineBookingConfirmedNotification(
                guestName: (string) $hold->guest_name,
                propertyName: $property->name,
                reference: $reservation->reference,
                shortCode: $reservation->short_code,
                arrival: $hold->arrival_date->toDateString(),
                departure: $hold->departure_date->toDateString(),
                roomNames: array_values($hold->lines->map(static fn (BookingHoldLine $line): string => $line->roomType->name)->unique()->all()),
                amount: $amount,
                manageUrl: $this->manageLink->url($hold),
            ));
        }

        Notification::send(
            $this->recipients->forPermission($property, PermissionEnum::ReservationsManage),
            new OnlineBookingReceivedNotification(
                property: $property,
                reference: $reservation->reference,
                guestName: (string) $hold->guest_name,
                arrival: $hold->arrival_date->toDateString(),
                amount: $amount,
            ),
        );
    }
}
