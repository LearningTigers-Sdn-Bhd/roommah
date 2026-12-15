<?php

declare(strict_types=1);

namespace App\Notifications\Platform;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

final class OperationsAlert extends Notification
{
    public function __construct(public readonly string $category, public readonly string $reference) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Roommah operations alert')
            ->line($this->category)
            ->line('Find reference '.$this->reference.' in the daily operations log. Check Horizon before retrying a failed job.');
    }
}
