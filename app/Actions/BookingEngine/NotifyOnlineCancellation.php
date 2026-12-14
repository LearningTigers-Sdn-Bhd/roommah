<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Enums\Staff\PermissionEnum;
use App\Models\Reservations\Reservation;
use App\Notifications\BookingEngine\OnlineBookingCancelledByGuestNotification;
use App\Notifications\BookingEngine\OnlineBookingCancelledNotification;
use App\Services\BookingEngine\BookingManageLink;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\Notification;

/**
 * Email the guest after a guest cancellation, and tell the property's reservation staff. The email goes to the
 * reservation's booker, because a hold empties its guest details after 30 days.
 */
final class NotifyOnlineCancellation
{
    public function __construct(
        private NotificationRecipients $recipients,
        private BookingManageLink $manageLink,
    ) {}

    public function __invoke(Reservation $reservation, string $refund): void
    {
        $reservation->loadMissing(['property.settings', 'booker']);
        $property = $reservation->property;
        $amount = $property->settings->currency.' '.$refund;
        $booker = $reservation->booker;
        $hold = $reservation->bookingHold()->first();

        if ($booker !== null && filled($booker->email)) {
            Notification::route('mail', (string) $booker->email)->notify(new OnlineBookingCancelledNotification(
                guestName: $booker->full_name,
                propertyName: $property->name,
                reference: $reservation->reference,
                refund: $amount,
                manageUrl: $hold === null ? rtrim((string) config('booking.site_url'), '/') : $this->manageLink->url($hold),
            ));
        }

        Notification::send(
            $this->recipients->forPermission($property, PermissionEnum::ReservationsManage),
            new OnlineBookingCancelledByGuestNotification(
                property: $property,
                reference: $reservation->reference,
                guestName: $booker === null ? (string) __('Guest') : $booker->full_name,
                refund: $amount,
            ),
        );
    }
}
