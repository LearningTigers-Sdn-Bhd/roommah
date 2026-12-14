<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelConnectionStatus;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelConnection;
use App\Models\Platform\Activity;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;

/**
 * Requests future OTA reservations through Channex for an active supported connection.
 */
final class ImportFutureBookings
{
    public function __construct(private ChannelManagerDriver $driver) {}

    public function __invoke(User $admin, ChannelConnection $connection): ChannelActionResult
    {
        $connection->loadMissing('otaChannel', 'channelProperty.property');
        $channel = $connection->otaChannel;
        $name = $channel->name;

        if (! $channel->canImportFutureBookings()) {
            return ChannelActionResult::failed(__(':channel cannot import bookings that already exist.', ['channel' => $name]));
        }

        if ($connection->status !== ChannelConnectionStatus::Active) {
            return ChannelActionResult::failed(__('Start :channel first, then import its bookings.', ['channel' => $name]));
        }

        try {
            $this->driver->loadFutureReservations((string) $connection->external_channel_id);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure(
                $exception,
                __('Channex could not load the future bookings of :channel.', ['channel' => $name]),
            );
        }

        $property = $connection->channelProperty->property;

        activity()
            ->performedOn($property)
            ->causedBy($admin)
            ->event('channel.bookings_imported')
            ->withProperties([
                'property_id' => $property->id,
                'connection_id' => $connection->id,
            ])
            ->tap(static function (Activity $activity) use ($property): void {
                $activity->property_id = $property->id;
            })
            ->log('Future OTA bookings requested through Channex');

        return ChannelActionResult::ok(__('Asked :channel for its future bookings. They arrive in a few minutes.', ['channel' => $name]));
    }
}
