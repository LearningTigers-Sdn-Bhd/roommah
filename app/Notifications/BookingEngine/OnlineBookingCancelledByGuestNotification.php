<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells the property's reservation staff that a guest cancelled a booking made on the booking website.
 */
final class OnlineBookingCancelledByGuestNotification extends PropertyNotification
{
    public readonly string $path;

    public function __construct(
        Property $property,
        public readonly string $reference,
        public readonly string $guestName,
        public readonly string $refund,
    ) {
        parent::__construct(NotificationType::OnlineBookingCancelled, $property->id);
        $this->path = route('reservations.index', ['property' => $property->code], absolute: false);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('Online booking :reference cancelled', ['reference' => $this->reference]))
            ->line(__(':guest cancelled the online booking. Refund: :refund.', ['guest' => $this->guestName, 'refund' => $this->refund]))
            ->action(__('Open reservations'), url($this->path));
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return [
            'title' => __('Online booking :reference cancelled', ['reference' => $this->reference]),
            'body' => __(':guest cancelled. Refund: :refund.', ['guest' => $this->guestName, 'refund' => $this->refund]),
            'url' => $this->path,
        ];
    }
}
