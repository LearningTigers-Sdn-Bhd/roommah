<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Integrations\Channex\ChannexRequestFailed;
use App\Integrations\Channex\ChannexRetryLater;
use App\Models\Channels\ChannelAlert;
use App\Models\Channels\ChannelBookingRevision;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelManagerDriver;

/**
 * Sends a revision acknowledgement to Channex and resolves matching open alerts.
 */
final class AcknowledgeChannelRevision
{
    public function __construct(private ChannelManagerDriver $driver) {}

    public function __invoke(ChannelBookingRevision $revision): ChannelActionResult
    {
        $revision->loadMissing('channelProperty');

        if ($revision->acknowledged_at !== null) {
            return ChannelActionResult::ok(__('Already acknowledged.'));
        }

        try {
            $this->driver->acknowledge($revision->revision_id);
        } catch (ChannexRetryLater) {
            return ChannelActionResult::failedForNow(__('Saved, but Channex did not take the acknowledgement yet. It will be sent again.'));
        } catch (ChannexRequestFailed) {
            return ChannelActionResult::failed(__('Saved, but Channex did not take the acknowledgement yet. It will be sent again.'));
        }

        $revision->update(['acknowledged_at' => now()]);

        ChannelAlert::query()
            ->where('channel_property_id', $revision->channel_property_id)
            ->where('revision_id', $revision->revision_id)
            ->open()
            ->update(['resolved_at' => now()]);

        return ChannelActionResult::ok(__('Booking saved.'));
    }
}
