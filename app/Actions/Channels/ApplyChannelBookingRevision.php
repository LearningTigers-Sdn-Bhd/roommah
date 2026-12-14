<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\Channels\RevisionKind;
use App\Models\Channels\ChannelBookingRevision;
use App\Models\Reservations\Reservation;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Channels\ChannelRevisionRefused;
use App\Services\Staff\PropertyOwners;
use Illuminate\Support\Facades\DB;

/**
 * Applies a single booking revision inside a serializing DB transaction: skips superseded older
 * revisions, routes New/Modified/Cancelled to dedicated actions, posts OTA payments, and marks processed.
 */
final class ApplyChannelBookingRevision
{
    public function __construct(
        private ChannelRevisionMapper $mapper,
        private PropertyOwners $propertyOwners,
        private CreateChannelReservation $createReservation,
        private ModifyChannelReservation $modifyReservation,
        private CancelChannelReservation $cancelReservation,
        private PostOtaCollectedPayment $postOtaCollectedPayment,
    ) {}

    /**
     * @return array{revision: ChannelBookingRevision, reservation: Reservation|null, channel_name: string|null, notify: bool}
     *
     * @throws ChannelRevisionRefused
     */
    public function __invoke(ChannelBookingRevision $revision): array
    {
        return DB::transaction(function () use ($revision): array {
            // Serialize concurrent workers/pulls processing revisions for the same booking.
            ChannelBookingRevision::query()
                ->where('channel_property_id', $revision->channel_property_id)
                ->where('external_booking_id', $revision->external_booking_id)
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id']);

            $locked = ChannelBookingRevision::query()
                ->with('channelProperty.property.settings')
                ->findOrFail($revision->id);

            if ($locked->processed_at !== null || $locked->superseded) {
                return ['revision' => $locked, 'reservation' => null, 'channel_name' => null, 'notify' => false];
            }

            if ($this->isStale($locked)) {
                $locked->update([
                    'superseded' => true,
                    'processed_at' => now(),
                    'error' => null,
                ]);

                return ['revision' => $locked, 'reservation' => null, 'channel_name' => null, 'notify' => false];
            }

            $channelProperty = $locked->channelProperty;
            $property = $channelProperty->property;
            $payload = $locked->payload;
            $actor = $this->propertyOwners->firstFor($property)
                ?? throw new ChannelRevisionRefused(__('The property has no owner to book as.'));

            $otaName = (string) ($payload['ota_name'] ?? '');
            $channel = $this->mapper->channel($otaName);
            $channelName = $this->mapper->channelName($channel, $otaName);

            $existing = $this->existingReservation($locked);

            if ($existing === null && $locked->kind !== RevisionKind::New) {
                throw new ChannelRevisionRefused(__('The earlier revision of this booking is not saved yet.'));
            }

            if ($locked->kind === RevisionKind::Cancelled) {
                ($this->cancelReservation)($actor, $existing, $channelName);
                $reservation = $existing;
            } else {
                $this->guardCurrency($property->settings->currency, $payload);
                $lines = $this->mapper->units($channelProperty, $payload, $channelName);
                $reservation = $existing === null
                    ? ($this->createReservation)($actor, $channelProperty, $payload, $lines, $channel, $otaName, $channelName, $this->mapper)
                    : ($this->modifyReservation)($actor, $existing, $lines, $this->mapper->rooms($channelProperty, $payload), $channelName, $this->mapper);

                ($this->postOtaCollectedPayment)($actor, $reservation, $locked);
            }

            $locked->update([
                'processed_at' => now(),
                'reservation_id' => $reservation->id,
                'error' => null,
            ]);

            return [
                'revision' => $locked,
                'reservation' => $reservation,
                'channel_name' => $channelName,
                'notify' => true,
            ];
        });
    }

    private function isStale(ChannelBookingRevision $revision): bool
    {
        if ($revision->inserted_at === null) {
            return false;
        }

        return ChannelBookingRevision::query()
            ->where('channel_property_id', $revision->channel_property_id)
            ->where('external_booking_id', $revision->external_booking_id)
            ->whereKeyNot($revision->id)
            ->whereNotNull('processed_at')
            ->where('superseded', false)
            ->where('inserted_at', '>', $revision->inserted_at)
            ->exists();
    }

    private function existingReservation(ChannelBookingRevision $revision): ?Reservation
    {
        $reservationId = ChannelBookingRevision::query()
            ->where('channel_property_id', $revision->channel_property_id)
            ->where('external_booking_id', $revision->external_booking_id)
            ->whereNotNull('reservation_id')
            ->whereKeyNot($revision->id)
            ->latest('id')
            ->value('reservation_id');

        if ($reservationId === null) {
            return null;
        }

        return Reservation::query()
            ->where('property_id', $revision->channelProperty->property_id)
            ->whereKey($reservationId)
            ->first() ?? throw new ChannelRevisionRefused(__('The linked reservation is unavailable for this property.'));
    }

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ChannelRevisionRefused
     */
    private function guardCurrency(string $propertyCurrency, array $payload): void
    {
        $currency = strtoupper((string) ($payload['currency'] ?? ''));

        if ($currency !== '' && $currency !== $propertyCurrency) {
            throw new ChannelRevisionRefused(__('The booking is in :currency, and the property uses :property.', [
                'currency' => $currency,
                'property' => $propertyCurrency,
            ]));
        }
    }
}
