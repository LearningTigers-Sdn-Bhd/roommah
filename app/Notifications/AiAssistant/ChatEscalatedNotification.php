<?php

declare(strict_types=1);

namespace App\Notifications\AiAssistant;

use Illuminate\Notifications\Notification;

final class ChatEscalatedNotification extends Notification
{
    public function __construct(private readonly int $propertyId, private readonly string $threadId) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, int|string> */
    public function toArray(object $notifiable): array
    {
        return ['property_id' => $this->propertyId, 'thread_id' => $this->threadId, 'message' => __('A guest asked for the front desk in assistant chat.')];
    }
}
