<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Models\Channels\ChannelConnection;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;

/**
 * Choose the rate plan a booking on an OTA rate that is not mapped at Channex is saved on, or clear it to refuse such
 * bookings. Only a plan of this property that is on Channex, for the booked room type, can be chosen. Nothing is sent to
 * Channex: an unmapped OTA rate must receive no prices or availability.
 */
final class SetChannelUnmappedRatePlan
{
    public function __invoke(User $admin, ChannelConnection $connection, ?int $ratePlanId): ChannelActionResult
    {
        $connection->loadMissing('channelProperty');

        if ($ratePlanId !== null) {
            $mappings = $connection->channelProperty->ratePlanMappings()->pluck('rate_plan_id')->all();

            if (! in_array($ratePlanId, $mappings, true)) {
                return ChannelActionResult::failed(__('Choose a rate plan of this property that is on the channel manager.'));
            }
        }

        $connection->update(['unmapped_rate_plan_id' => $ratePlanId]);

        activity()
            ->performedOn($connection->channelProperty->property)
            ->causedBy($admin)
            ->event('channel.unmapped_rate_plan')
            ->withProperties(['connection_id' => $connection->id, 'rate_plan_id' => $ratePlanId])
            ->log('Unmapped OTA rate plan set');

        return ChannelActionResult::ok($ratePlanId === null
            ? __('Bookings on OTA rates that are not mapped are refused.')
            : __('Bookings on OTA rates that are not mapped are saved on the chosen plan at the OTA price.'));
    }
}
