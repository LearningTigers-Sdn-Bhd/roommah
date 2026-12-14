<?php

declare(strict_types=1);

namespace App\Notifications\AiAssistant;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Notifications\Notifications\PropertyNotification;

final class ChatEscalatedNotification extends PropertyNotification
{
    private readonly string $path;

    public function __construct(Property $property, string $threadId)
    {
        parent::__construct(NotificationType::AiChatEscalated, $property->id);
        $this->path = route('ai-assistant.inbox.index', ['property' => $property->code, 'thread' => $threadId], absolute: false);
    }

    /** @return array<string, string> */
    public function toDatabase(object $notifiable): array
    {
        return ['title' => __('Guest chat needs attention'), 'body' => __('A guest asked for the front desk.'), 'url' => $this->path];
    }
}
