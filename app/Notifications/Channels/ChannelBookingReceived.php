<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Enums\Notifications\NotificationType;

/**
 * Notifies reservation staff when a new channel booking is recorded.
 */
final class ChannelBookingReceived extends ChannelReservationNotification
{
    public function __construct(
        int $propertyId,
        int $reservationId,
        string $reference,
        string $propertyCode,
        string $propertyName,
        string $channelName,
        string $arrivalDate,
        bool $overCapacity = false,
    ) {
        parent::__construct(
            NotificationType::ChannelBookingReceived,
            $propertyId,
            $reservationId,
            $reference,
            $propertyCode,
            $propertyName,
            $channelName,
            $arrivalDate,
            $overCapacity,
        );
    }

    protected function title(): string
    {
        return __(':channel booking :reference', ['channel' => $this->channelName, 'reference' => $this->reference]);
    }

    protected function body(): string
    {
        if ($this->overCapacity) {
            return __('A booking from :channel was saved as :reference over remaining capacity. Arrival: :date.', [
                'channel' => $this->channelName,
                'reference' => $this->reference,
                'date' => $this->arrivalDate,
            ]);
        }

        return __('A booking from :channel was saved as :reference. Arrival: :date.', [
            'channel' => $this->channelName,
            'reference' => $this->reference,
            'date' => $this->arrivalDate,
        ]);
    }
}
