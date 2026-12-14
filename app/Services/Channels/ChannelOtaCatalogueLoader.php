<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelConnection;

/**
 * Reads the OTA's rooms and rates for a connection, through Channex. It writes nothing.
 */
final class ChannelOtaCatalogueLoader
{
    public function __construct(private ChannelManagerDriver $driver) {}

    public function __invoke(ChannelConnection $connection): ChannelOtaCatalogue
    {
        $connection->loadMissing('otaChannel');
        $ota = $connection->otaChannel;

        try {
            $details = $this->driver->mappingDetails((string) $ota->channex_code, $connection->settings);
        } catch (ChannexRetryLater) {
            return new ChannelOtaCatalogue(ChannelActionResult::failedForNow(__('Channex is busy or not reachable. Try again in a minute.')));
        } catch (ChannexRequestFailed) {
            return new ChannelOtaCatalogue(ChannelActionResult::failed(
                __(':channel did not give its rooms and rates. Check the hotel ID and that Channex is the provider in the extranet.', ['channel' => $ota->name]),
            ));
        }

        return new ChannelOtaCatalogue(
            ChannelActionResult::ok(__('Rooms and rates fetched from :channel.', ['channel' => $ota->name])),
            (string) ($details['pricing_type'] ?? ''),
            array_values(is_array($details['rooms'] ?? null) ? $details['rooms'] : []),
        );
    }
}
