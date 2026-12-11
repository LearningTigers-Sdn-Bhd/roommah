<?php

declare(strict_types=1);

namespace App\Notifications\Notifications;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;

final class PropertyDatabaseChannel extends DatabaseChannel
{
    /**
     * @param  mixed  $notifiable
     * @return array<string, mixed>
     */
    protected function buildPayload($notifiable, Notification $notification): array
    {
        /** @var array<string, mixed> $payload */
        $payload = parent::buildPayload($notifiable, $notification);

        if ($notification instanceof PropertyNotification) {
            $payload['property_id'] = $notification->propertyId;
        }

        return $payload;
    }
}
