<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\ChannelBookingRevision;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;

/**
 * Retries ingesting or acknowledging a previously refused booking revision.
 */
final class RetryChannelRevision
{
    public function __construct(private IngestChannelBooking $ingestChannelBooking) {}

    public function __invoke(User $actor, ChannelBookingRevision $revision): ChannelActionResult
    {
        if ($revision->acknowledged_at !== null) {
            return ChannelActionResult::failed(__('The booking is already saved.'));
        }

        $revision->loadMissing('channelProperty.property');
        $result = ($this->ingestChannelBooking)($revision);
        $property = $revision->channelProperty->property;

        activity()
            ->performedOn($property)
            ->causedBy($actor)
            ->event('channel_revision.retried')
            ->withProperties([
                'property_id' => $property->id,
                'revision_id' => $revision->revision_id,
                'ok' => $result->ok,
            ])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Channel booking retried');

        return $result;
    }
}
