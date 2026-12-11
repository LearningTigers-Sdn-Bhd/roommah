<?php

declare(strict_types=1);

namespace App\Notifications\Notifications;

use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

abstract class PropertyNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 30;

    public function __construct(
        public readonly NotificationType $type,
        public readonly int $propertyId,
    ) {
        $this->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->type->value;
    }

    /**
     * Runs once per recipient inside the request that sends, so it makes no queries.
     * shouldSend() decides when each queued channel is delivered.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return [];
        }

        return array_column($this->type->channels(), 'value');
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        $property = Property::query()->find($this->propertyId);

        return $notifiable instanceof User
            && $property !== null
            && in_array($channel, app(NotificationPreferences::class)->channelsFor($notifiable, $this->type, $property), true);
    }
}
