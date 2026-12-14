<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelConnectionStatus;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelConnection;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;

/**
 * Stop sending to the OTA and stop collecting its bookings. Channex keeps the connection and its mapping, and the
 * admin starts it again with Activate.
 */
final class PauseChannel
{
    public function __construct(private ChannelManagerDriver $driver) {}

    public function __invoke(User $admin, ChannelConnection $connection): ChannelActionResult
    {
        $connection->loadMissing('otaChannel', 'channelProperty.property');
        $name = $connection->otaChannel->name;

        if ($connection->status !== ChannelConnectionStatus::Active) {
            return ChannelActionResult::failed(__(':channel is not active.', ['channel' => $name]));
        }

        try {
            $this->driver->deactivate((string) $connection->external_channel_id);
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure($exception, __('Channex refused to pause :channel.', ['channel' => $name]));
        }

        $connection->update(['status' => ChannelConnectionStatus::Paused]);

        activity()
            ->performedOn($connection->channelProperty->property)
            ->causedBy($admin)
            ->event('channel.paused')
            ->withProperties(['connection_id' => $connection->id])
            ->log('OTA paused through Channex');

        return ChannelActionResult::ok(__(':channel is paused. Nothing is sent to it until you start it again.', ['channel' => $name]));
    }
}
