<?php

declare(strict_types=1);

namespace App\Actions\Notifications;

use App\Enums\Notifications\NotificationChannel;
use App\Enums\Notifications\NotificationType;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdatePropertyNotificationSetting
{
    public function __invoke(
        User $actor,
        Property $property,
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

        DB::transaction(function () use ($actor, $property, $type, $channel, $enabled): void {
            if ($enabled === $type->defaultEnabled($channel)) {
                $property->notificationSettings()
                    ->where('type', $type->value)
                    ->where('channel', $channel->value)
                    ->delete();
            } else {
                $property->notificationSettings()->updateOrCreate(
                    ['type' => $type->value, 'channel' => $channel->value],
                    ['enabled' => $enabled],
                );
            }

            $property->unsetRelation('notificationSettings');

            activity()
                ->performedOn($property)
                ->causedBy($actor)
                ->event('notifications.setting-updated')
                ->withProperties([
                    'type' => $type->value,
                    'channel' => $channel->value,
                    'enabled' => $enabled,
                ])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Property notification setting updated');
        });
    }
}
