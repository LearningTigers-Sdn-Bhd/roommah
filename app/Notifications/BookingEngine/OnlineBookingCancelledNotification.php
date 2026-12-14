<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The guest's cancellation email. A refund can take up to 10 days, so the email says what was refunded, not that it has
 * arrived.
 */
final class OnlineBookingCancelledNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $guestName,
        public readonly string $propertyName,
        public readonly string $reference,
        public readonly string $refund,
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
            ->subject(__('Your booking at :property is cancelled', ['property' => $this->propertyName]))
            ->greeting(__('Dear :name,', ['name' => $this->guestName]))
            ->line(__('Booking :reference is cancelled.', ['reference' => $this->reference]))
            ->line(__('We are refunding :amount. It can take up to 10 days to appear.', ['amount' => $this->refund]))
            ->action(__('View your booking'), $this->manageUrl);
    }
}
