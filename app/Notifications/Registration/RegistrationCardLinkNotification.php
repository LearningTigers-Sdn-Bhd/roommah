<?php

declare(strict_types=1);

namespace App\Notifications\Registration;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class RegistrationCardLinkNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $propertyName,
        public readonly string $signingUrl,
        public readonly string $expiresAtFormatted,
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
            ->subject(__('Registration card for your stay at :property', ['property' => $this->propertyName]))
            ->line(__('Please review and sign your registration card before arrival.'))
            ->action(__('Sign registration card'), $this->signingUrl)
            ->line(__('This link expires on :date.', ['date' => $this->expiresAtFormatted]));
    }
}
