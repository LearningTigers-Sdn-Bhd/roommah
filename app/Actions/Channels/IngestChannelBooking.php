<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\ChannelAlertEvent;
use App\Enums\Channels\RevisionKind;
use App\Models\Channels\ChannelBookingRevision;
use App\Notifications\Channels\ChannelBookingCancelled;
use App\Notifications\Channels\ChannelBookingReceived;
use App\Services\Channels\ChannelActionResult;
use App\Services\Channels\ChannelRevisionRefused;

/**
 * Coordinates durable revision ingestion: saves first in a serialized transaction, records an
 * actionable alert on refusal without acknowledging, notifies staff, and acknowledges last.
 */
final class IngestChannelBooking
{
    public function __construct(
        private ApplyChannelBookingRevision $applyRevision,
        private NotifyChannelReservationStaff $notifyStaff,
        private RecordChannelAlert $recordChannelAlert,
        private AcknowledgeChannelRevision $acknowledgeRevision,
    ) {}

    public function __invoke(ChannelBookingRevision $revision): ChannelActionResult
    {
        if ($revision->acknowledged_at !== null) {
            return ChannelActionResult::ok(__('Already acknowledged.'));
        }

        $revision->loadMissing('channelProperty.property');

        if ($revision->processed_at === null) {
            try {
                $outcome = ($this->applyRevision)($revision);
            } catch (ChannelRevisionRefused $refused) {
                $revision->update(['error' => $refused->getMessage()]);

                ($this->recordChannelAlert)($revision->channelProperty, ChannelAlertEvent::BookingNotSaved, [
                    'booking_id' => $revision->external_booking_id,
                    'revision_id' => $revision->revision_id,
                    'message' => $refused->getMessage(),
                ]);

                return ChannelActionResult::failed($refused->getMessage());
            }

            $revision = $outcome['revision'];

            if ($outcome['notify'] && $outcome['reservation'] !== null && $outcome['channel_name'] !== null) {
                match ($revision->kind) {
                    RevisionKind::New => ($this->notifyStaff)($outcome['reservation'], ChannelBookingReceived::class, $outcome['channel_name']),
                    RevisionKind::Cancelled => ($this->notifyStaff)($outcome['reservation'], ChannelBookingCancelled::class, $outcome['channel_name']),
                    RevisionKind::Modified => null,
                };
            }
        }

        return ($this->acknowledgeRevision)($revision);
    }
}
