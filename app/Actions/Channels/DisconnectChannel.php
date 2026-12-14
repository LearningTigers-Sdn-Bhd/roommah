<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelConnectionStatus;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Channels\ChannelConnection;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;
use Illuminate\Support\Facades\DB;

/**
 * Remove the connection at Channex (stopping it first when it is running) and forget it here with its mapping. Bookings
 * it brought stay, with no connection. The hotel id is free for another connection afterwards. Nothing is forgotten
 * here unless Channex is done with it.
 */
final class DisconnectChannel
{
    public function __construct(private ChannelManagerDriver $driver) {}

    public function __invoke(User $admin, ChannelConnection $connection): ChannelActionResult
    {
        $connection->loadMissing('otaChannel', 'channelProperty.property');
        $name = $connection->otaChannel->name;

        try {
            if ($connection->external_channel_id !== null) {
                if ($connection->status === ChannelConnectionStatus::Active) {
                    $this->driver->deactivate($connection->external_channel_id);
                }

                $this->driver->deleteChannel($connection->external_channel_id);
            }
        } catch (ChannexRetryLater|ChannexRequestFailed $exception) {
            return ChannelActionResult::fromProviderFailure($exception, __('Channex refused to remove :channel.', ['channel' => $name]));
        }

        DB::transaction(function () use ($connection): void {
            ChannelBookingRevision::query()->where('channel_connection_id', $connection->id)->update(['channel_connection_id' => null]);
            $connection->delete();
        });

        activity()
            ->performedOn($connection->channelProperty->property)
            ->causedBy($admin)
            ->event('channel.disconnected')
            ->withProperties(['ota_channel_id' => $connection->ota_channel_id, 'connection_id' => $connection->id])
            ->log('OTA disconnected from Channex');

        return ChannelActionResult::ok(__(':channel disconnected.', ['channel' => $name]));
    }
}
