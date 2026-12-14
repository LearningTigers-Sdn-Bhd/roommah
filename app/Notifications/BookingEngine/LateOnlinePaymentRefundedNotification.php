<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells a guest whose late payment found its rooms taken that the whole payment is being refunded, and that they can
 * book again.
 */
final class LateOnlinePaymentRefundedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $guestName,
        public readonly string $propertyName,
        public readonly string $amount,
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
            ->subject(__('We could not keep your room at :property', ['property' => $this->propertyName]))
            ->greeting(__('Dear :name,', ['name' => $this->guestName]))
            ->line(__('Your payment arrived after the room was released, and the room is now taken.'))
            ->line(__('We are refunding :amount in full. It can take up to 10 days to appear.', ['amount' => $this->amount]))
            ->line(__('Please book again on our website to choose another room.'));
    }
}
