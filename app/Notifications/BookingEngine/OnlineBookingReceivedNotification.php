<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the property's reservation staff that a guest paid and a booking was made on the booking website.
 */
final class OnlineBookingReceivedNotification extends PropertyNotification
{
    public readonly string $path;

    public function __construct(
        Property $property,
        public readonly string $reference,
        public readonly string $guestName,
        public readonly string $arrival,
        public readonly string $amount,
    ) {
        parent::__construct(NotificationType::OnlineBookingReceived, $property->id);
        $this->path = route('reservations.index', ['property' => $property->code], absolute: false);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Online booking :reference', ['reference' => $this->reference]))
            ->line(__(':guest booked online for :arrival, paid :amount.', ['guest' => $this->guestName, 'arrival' => $this->arrival, 'amount' => $this->amount]))
            ->action(__('Open reservations'), url($this->path));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('Online booking :reference', ['reference' => $this->reference]),
            'body' => __(':guest paid :amount for :arrival.', ['guest' => $this->guestName, 'amount' => $this->amount, 'arrival' => $this->arrival]),
            'url' => $this->path,
        ];
    }
}
