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
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        if (! $notifiable instanceof User) {
            return [];
        }

        $property = $this->property();

        if ($property === null) {
            return [];
        }

        return app(NotificationPreferences::class)->channelsFor($notifiable, $this->type, $property);
    }

    public function shouldSend(object $notifiable, string $channel): bool
    {
        return in_array($channel, $this->via($notifiable), true);
    }

    protected function property(): ?Property
    {
        return Property::query()->find($this->propertyId);
    }
}
