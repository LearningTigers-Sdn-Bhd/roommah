<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\ChannelAlert;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;

/**
 * Closes an open channel alert once an admin has handled it.
 */
final class ResolveChannelAlert
{
    public function __invoke(User $actor, ChannelAlert $alert): ChannelActionResult
    {
        if ($alert->resolved_at !== null) {
            return ChannelActionResult::failed(__('The alert is already closed.'));
        }

        $alert->loadMissing('channelProperty.property');
        $alert->update(['resolved_at' => now()]);
        $property = $alert->channelProperty->property;

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('channel_alert.resolved')
            ->withProperties([
                'property_id' => $property->id,
                'alert_id' => $alert->id,
                'event' => $alert->event->value,
            ])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Channel alert closed');

        return ChannelActionResult::ok(__('Alert closed.'));
    }
}
