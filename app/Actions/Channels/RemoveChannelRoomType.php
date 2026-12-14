<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelRatePlanMapping;
use App\Models\Channels\ChannelRoomTypeMapping;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;

/**
 * Remove a room type from Channex, then forget its mapping. Its rate plans must be removed first, because Channex keeps
 * a room type that still has plans.
 */
final class RemoveChannelRoomType
{
    public function __construct(private ChannelManagerDriver $driver) {}

    public function __invoke(User $admin, ChannelRoomTypeMapping $mapping): ChannelActionResult
    {
        $mapping->loadMissing('channelProperty.property');

        if (ChannelRatePlanMapping::query()
            ->where('channel_property_id', $mapping->channel_property_id)
            ->where('room_type_id', $mapping->room_type_id)
            ->exists()) {
            return ChannelActionResult::failed(__('Remove the rate plans of this room type first.'));
        }

        try {
            $this->driver->removeRoomType($mapping->external_room_type_id);
        } catch (ChannexRetryLater) {
            return ChannelActionResult::failedForNow(__('Channex is busy or not reachable. Try again in a minute.'));
        } catch (ChannexRequestFailed $exception) {
            return ChannelActionResult::failed(__('Channex refused to remove the room type (:status).', ['status' => $exception->status]));
        }

        $mapping->delete();

        activity()
            ->performedOn($mapping->channelProperty->property)
            ->causedBy($admin)
            ->event('channel.room_type_removed')
            ->withProperties(['room_type_id' => $mapping->room_type_id])
            ->log('Room type removed from Channex');

        return ChannelActionResult::ok(__('The room type was removed from Channex.'));
    }
}
