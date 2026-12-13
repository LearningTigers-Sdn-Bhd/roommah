<?php

declare(strict_types=1);

namespace App\Notifications\FrontDesk;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class StayCheckedOutThanksNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $propertyName,
        public readonly string $guestFirstName,
        public readonly string $reference,
        public readonly string $arrivalDate,
        public readonly string $departureDate,
    ) {}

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
            ->subject(__('Thank you for staying at :property', ['property' => $this->propertyName]))
            ->greeting(__('Hello :name,', ['name' => $this->guestFirstName]))
            ->line(__('Thank you for staying with us at :property (Reference :reference, :arrival to :departure).', [
                'property' => $this->propertyName,
                'reference' => $this->reference,
                'arrival' => $this->arrivalDate,
                'departure' => $this->departureDate,
            ]))
            ->line(__('We hope to welcome you back soon.'));
    }
}
