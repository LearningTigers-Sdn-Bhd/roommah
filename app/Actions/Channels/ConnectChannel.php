<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelConnectionStatus;
use App\Integrations\Channex\ChannexChannelMapper;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\OtaChannel;
use App\Models\User;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelConnectionChecker;
use App\Services\Channels\ChannelManagerDriver;

/**
 * Test the OTA settings, create the connection at Channex (disabled, no rate mapping yet) and save it as a draft.
 * Channex allows one connection per hotel id on the account, so a hotel id used elsewhere is refused there and nothing
 * is saved here. No OTA password is read or stored: `settings` is the adapter payload only.
 */
final class ConnectChannel
{
    public function __construct(
        private ChannelManagerDriver $driver,
        private ChannelConnectionChecker $checker,
        private ChannexChannelMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function __invoke(User $admin, ChannelProperty $channelProperty, OtaChannel $ota, array $input): ChannelActionResult
    {
        if ($channelProperty->connections()->where('ota_channel_id', $ota->id)->exists()) {
            return ChannelActionResult::failed(__(':channel is already connected for this property.', ['channel' => $ota->name]));
        }

        $check = ($this->checker)($ota, $input);

        if (! $check->result->ok) {
            return $check->result;
        }

        $channelProperty->loadMissing('property');
        $payload = $this->mapper->createPayload(
            (string) $ota->channex_code,
            "{$ota->name} - {$channelProperty->property->name}",
            (string) config('services.channex.group_id'),
            $channelProperty->external_property_id,
            $check->settings,
        );

        try {
            $channel = $this->driver->createChannel($payload);
        } catch (ChannexRetryLater) {
            return ChannelActionResult::failedForNow(__('Channex is busy or not reachable. Try again in a minute.'));
        } catch (ChannexRequestFailed) {
            return ChannelActionResult::failed(__('Channex refused the :channel connection. The hotel ID may already be connected to another property.', ['channel' => $ota->name]));
        }

        $connection = ChannelConnection::query()->create([
            'channel_property_id' => $channelProperty->id,
            'ota_channel_id' => $ota->id,
            'external_channel_id' => $channel['id'],
            'settings' => $check->settings,
            'status' => ChannelConnectionStatus::Draft,
        ]);

        activity()
            ->performedOn($channelProperty->property)
            ->causedBy($admin)
            ->event('channel.connected')
            ->withProperties(['ota_channel_id' => $ota->id, 'connection_id' => $connection->id])
            ->log('OTA connected through Channex');

        return ChannelActionResult::ok(__(':channel connected to hotel :hotel.', [
            'channel' => $ota->name,
            'hotel' => ChannelConnection::hotelIdFrom($check->settings),
        ]));
    }
}
