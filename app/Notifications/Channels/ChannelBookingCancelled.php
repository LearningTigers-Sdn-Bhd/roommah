<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Enums\Notifications\NotificationType;

/**
 * Notifies reservation staff when a channel cancels an existing booking.
 */
final class ChannelBookingCancelled extends ChannelReservationNotification
{
    public function __construct(
        int $propertyId,
        int $reservationId,
        string $reference,
        string $propertyCode,
        string $propertyName,
        string $channelName,
        string $arrivalDate,
    ) {
        parent::__construct(
            NotificationType::ChannelBookingCancelled,
            $propertyId,
            $reservationId,
            $reference,
            $propertyCode,
            $propertyName,
            $channelName,
            $arrivalDate,
        );
    }

    protected function title(): string
    {
        return __(':channel cancelled :reference', ['channel' => $this->channelName, 'reference' => $this->reference]);
    }

    protected function body(): string
    {
        return __(':channel cancelled :reference. Arrival was :date.', [
            'channel' => $this->channelName,
            'reference' => $this->reference,
            'date' => $this->arrivalDate,
        ]);
    }
}
