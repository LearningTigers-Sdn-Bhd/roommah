<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Models\Property\Property;
use App\Models\User;

final class NotificationPreferences
{
    public function __construct(
        private readonly NotificationRecipients $recipients,
    ) {}

    /**
     * Delivery channels enabled for the user at the given property.
     *
     * @return list<string>
     */
    public function channelsFor(User $user, NotificationType $type, ?Property $property = null): array
    {
        if ($property === null || ! $this->recipients->canReceive($user, $property, $type)) {
            return [];
        }

        $channels = [];

        foreach ($type->channels() as $channel) {
            if ($this->isChannelEnabled($user, $property, $type, $channel)) {
                $channels[] = $channel->value;
            }
        }

        return $channels;
    }

    public function isChannelEnabled(
        User $user,
        Property $property,
        NotificationType $type,
        NotificationChannel $channel,
    ): bool {
        if (! $type->supportsChannel($channel)) {
            return false;
        }

        if (! $type->canOptOut($channel)) {
            return true;
        }

        return $type->defaultEnabled($channel);
    }
}
