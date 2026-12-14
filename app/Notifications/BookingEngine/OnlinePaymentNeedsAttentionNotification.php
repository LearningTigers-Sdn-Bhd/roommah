<?php

declare(strict_types=1);

namespace App\Notifications\BookingEngine;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Tells staff who may refund that a paid order could not become a booking, or matched none of ours. Money must not move
 * quietly. See SEC-07.
 */
final class OnlinePaymentNeedsAttentionNotification extends PropertyNotification
{
    public readonly string $path;

    public function __construct(
        Property $property,
        public readonly string $subject,
        public readonly string $body,
    ) {
        parent::__construct(NotificationType::OnlinePaymentNeedsAttention, $property->id);
        $this->path = route('reservations.index', ['property' => $property->code], absolute: false);
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->line($this->body);
    }

    /**
     * @return array<string, string>
     */
    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->subject, 'body' => $this->body, 'url' => $this->path];
    }
}
