<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells platform admins that Curlec reported a paid order we did not create. The event is kept, because money moved.
 * See SEC-07.
 */
final class UnmatchedGatewayPaymentNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $orderId,
        public readonly string $amount,
        public readonly string $currency,
        public readonly string $mode,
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
            ->subject(__('Curlec reported a payment we did not create'))
            ->line(__('Order :order for :currency :amount in :mode mode matched none of our orders.', [
                'order' => $this->orderId,
                'currency' => $this->currency,
                'amount' => $this->amount,
                'mode' => $this->mode,
            ]))
            ->line(__('The event is kept. Check the Curlec dashboard before refunding it.'));
    }
}
