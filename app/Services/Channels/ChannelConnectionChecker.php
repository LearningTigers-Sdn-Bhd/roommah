<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Integrations\Channex\ChannexChannelMapper;
use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelConnection;
use App\Models\Channels\OtaChannel;

/**
 * Asks the OTA, through Channex, whether it knows the hotel id and accepts Channex as its provider. It writes nothing.
 */
final class ChannelConnectionChecker
{
    public function __construct(
        private ChannelManagerDriver $driver,
        private ChannexChannelMapper $mapper,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function __invoke(OtaChannel $ota, array $input): ChannelConnectionCheck
    {
        if (! $ota->isConnectable()) {
            return new ChannelConnectionCheck(ChannelActionResult::failed(
                $ota->channex_code === null
                    ? __(':channel has no Channex adapter. Connect it in Channex by hand.', ['channel' => $ota->name])
                    : __(':channel cannot be connected from here.', ['channel' => $ota->name]),
            ));
        }

        try {
            $settings = $this->mapper->settings($this->driver->adapter((string) $ota->channex_code), $input);

            if (ChannelConnection::hotelIdFrom($settings) === null) {
                return new ChannelConnectionCheck(ChannelActionResult::failed(__('Enter the :channel hotel ID first.', ['channel' => $ota->name])));
            }

            $test = $this->driver->testConnection((string) $ota->channex_code, $settings);
        } catch (ChannexRetryLater) {
            return new ChannelConnectionCheck(ChannelActionResult::failedForNow(__('Channex is busy or not reachable. Try again in a minute.')));
        } catch (ChannexRequestFailed) {
            return new ChannelConnectionCheck(ChannelActionResult::failed(__('Channex refused the :channel settings. Check the hotel ID, then test again.', ['channel' => $ota->name])));
        }

        if (! $test['success']) {
            return new ChannelConnectionCheck(ChannelActionResult::failed(
                __(':channel refused the connection. Choose Channex as the provider in the extranet, check the hotel ID, then test again.', ['channel' => $ota->name]),
            ));
        }

        return new ChannelConnectionCheck(
            ChannelActionResult::ok(__(':channel sees Channex as the provider for hotel :hotel.', [
                'channel' => $ota->name,
                'hotel' => ChannelConnection::hotelIdFrom($settings),
            ])),
            $settings,
        );
    }
}
