<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Staff\PermissionEnum;
use App\Models\Reservations\Reservation;
use App\Notifications\Channels\ChannelBookingCancelled;
use App\Notifications\Channels\ChannelBookingReceived;
use App\Services\Notifications\NotificationRecipients;
use Illuminate\Support\Facades\Notification;

/**
 * Notifies reservation managers when an OTA booking arrives or cancels. Failures never roll back the booking.
 */
final class NotifyChannelReservationStaff
{
    public function __construct(private NotificationRecipients $recipients) {}

    /**
     * @param  class-string<ChannelBookingReceived|ChannelBookingCancelled>  $notificationClass
     */
    public function __invoke(Reservation $reservation, string $notificationClass, string $channelName): void
    {
        $reservation->loadMissing('property');
        $property = $reservation->property;
        $recipients = $this->recipients->forPermission($property, PermissionEnum::ReservationsManage);

        if ($recipients->isEmpty()) {
            return;
        }

        $arrival = $reservation->units()->min('arrival_date');
        $arrivalDate = is_string($arrival) ? $arrival : now()->toDateString();

        if ($notificationClass === ChannelBookingCancelled::class) {
            Notification::send($recipients, new ChannelBookingCancelled(
                propertyId: $property->id,
                reservationId: $reservation->id,
                reference: $reservation->reference,
                propertyCode: $property->code,
                propertyName: $property->name,
                channelName: $channelName,
                arrivalDate: $arrivalDate,
            ));

            return;
        }

        $overCapacity = $reservation->units()->where('over_capacity', true)->exists();

        Notification::send($recipients, new ChannelBookingReceived(
            propertyId: $property->id,
            reservationId: $reservation->id,
            reference: $reservation->reference,
            propertyCode: $property->code,
            propertyName: $property->name,
            channelName: $channelName,
            arrivalDate: $arrivalDate,
            overCapacity: $overCapacity,
        ));
    }
}
