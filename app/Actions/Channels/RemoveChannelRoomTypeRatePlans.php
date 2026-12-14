<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;

/**
 * Remove every rate plan of one room type from Channex, in order. It stops at the first refusal: the ones removed
 * before stay removed, and the message says how many went.
 */
final class RemoveChannelRoomTypeRatePlans
{
    public function __construct(private RemoveChannelRatePlan $removeRatePlan) {}

    public function __invoke(User $admin, ChannelRoomTypeMapping $mapping): ChannelActionResult
    {
        $mapping->loadMissing('channelProperty.property');
        $mappings = $mapping->channelProperty->ratePlanMappings()
            ->where('room_type_id', $mapping->room_type_id)
            ->orderBy('id')
            ->get();
        $removed = 0;

        foreach ($mappings as $ratePlanMapping) {
            $result = ($this->removeRatePlan)($admin, $ratePlanMapping);

            if (! $result->ok) {
                return ChannelActionResult::failed(__(':count of :total rate plans removed. :reason', [
                    'count' => $removed,
                    'total' => $mappings->count(),
                    'reason' => $result->message,
                ]));
            }

            $removed++;
        }

        return ChannelActionResult::ok(__(':count rate plans removed from Channex.', ['count' => $removed]));
    }
}
