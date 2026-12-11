<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Exceptions\ActionRefused;
use App\Models\User;
use App\Services\Notifications\NotificationPreferences;

final class UpdateUserNotificationPreference
{
    public function __construct(
        private readonly NotificationPreferences $preferences,
    ) {}

    public function __invoke(
        User $user,
        NotificationType $type,
        NotificationChannel $channel,
        bool $enabled,
    ): void {
        if (! $type->supportsChannel($channel)) {
            throw ActionRefused::because(
                __('This notification does not support the selected channel.'),
                'unsupported_notification_channel',
            );
        }

        if (! $type->canOptOut($channel)) {
            throw ActionRefused::because(
                __('This notification is required and cannot be turned off.'),
                'mandatory_notification',
            );
        }

        if ($this->preferences->enablingProperty($user, $type, $channel) === null) {
            throw ActionRefused::because(
                __('This notification is disabled by your property or not available for your role.'),
                'notification_disabled_by_property',
            );
        }

        if ($enabled === $type->defaultEnabled($channel)) {
            $user->notificationPreferences()
                ->where('type', $type->value)
                ->where('channel', $channel->value)
                ->delete();
        } else {
            $user->notificationPreferences()->updateOrCreate(
                ['type' => $type->value, 'channel' => $channel->value],
                ['enabled' => $enabled],
            );
        }

        $user->unsetRelation('notificationPreferences');
    }
}
