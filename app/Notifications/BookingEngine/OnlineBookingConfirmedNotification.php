<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The guest's confirmation email, with the booking code and the Manage booking link. The link is the hold's long random
 * token, so a booking needs no second token.
 */
final class OnlineBookingConfirmedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param  list<string>  $roomNames
     */
    public function __construct(
        public readonly string $guestName,
        public readonly string $propertyName,
        public readonly string $reference,
        public readonly string $shortCode,
        public readonly string $arrival,
        public readonly string $departure,
        public readonly array $roomNames,
        public readonly string $amount,
        public readonly string $manageUrl,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Your booking at :property is confirmed', ['property' => $this->propertyName]))
            ->greeting(__('Dear :name,', ['name' => $this->guestName]))
            ->line(__('Thank you for booking with :property.', ['property' => $this->propertyName]))
            ->line(__('Booking :reference (:code)', ['reference' => $this->reference, 'code' => $this->shortCode]))
            ->line(__('Stay: :arrival to :departure', ['arrival' => $this->arrival, 'departure' => $this->departure]))
            ->line(__('Rooms: :rooms', ['rooms' => implode(', ', $this->roomNames)]))
            ->line(__('Paid online: :amount', ['amount' => $this->amount]))
            ->action(__('Manage your booking'), $this->manageUrl);
    }
}
