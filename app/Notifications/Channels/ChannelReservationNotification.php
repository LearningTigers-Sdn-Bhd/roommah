<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Enums\Notifications\NotificationType;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Shared notification envelope for channel booking arrival and cancellation alerts sent to reservation staff.
 */
abstract class ChannelReservationNotification extends PropertyNotification
{
    public readonly string $path;

    public function __construct(
        NotificationType $type,
        int $propertyId,
        public readonly int $reservationId,
        public readonly string $reference,
        public readonly string $propertyCode,
        public readonly string $propertyName,
        public readonly string $channelName,
        public readonly string $arrivalDate,
        public readonly bool $overCapacity = false,
    ) {
        parent::__construct($type, $propertyId);

        $this->path = route('reservations.show', ['property' => $propertyCode, 'reservation' => $reservationId], absolute: false);
    }

    abstract protected function title(): string;

    abstract protected function body(): string;

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title())
            ->line($this->body());

        if ($this->overCapacity) {
            $mail->line(__('This OTA booking exceeded remaining room-type capacity and requires room-assignment review.'));
        }

        return $mail->action(__('Open reservation'), url($this->path));
    }

    /**
     * @return array<string, mixed>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => $this->title(),
            'body' => $this->body(),
            'url' => $this->path,
            'reservation_id' => $this->reservationId,
            'property_code' => $this->propertyCode,
            'over_capacity' => $this->overCapacity,
        ];
    }
}
