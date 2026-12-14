<?php

declare(strict_types=1);

namespace App\Actions\Channels;

use App\Enums\BusinessDates\DocumentType;
use App\Enums\Reservations\BillingMode;
use App\Enums\Reservations\ReservationStatus;
use App\Models\Channels\ChannelProperty;
use App\Models\Channels\OtaChannel;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\BusinessDates\NextDocumentNumber;
use App\Services\Channels\ChannelRevisionMapper;
use App\Services\Channels\ChannelUnmappedRates;
use App\Services\Reservations\ReservationShortCode;

/**
 * Resolves guest and OTA booking source and persists the header Reservation row for a channel booking.
 */
final class PrepareChannelReservation
{
    public function __construct(
        private ResolveChannelGuest $resolveGuest,
        private EnsureOtaBookingSource $ensureOtaBookingSource,
        private ChannelUnmappedRates $unmappedRates,
        private NextDocumentNumber $nextDocumentNumber,
        private ReservationShortCode $reservationShortCode,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __invoke(
        User $actor,
        ChannelProperty $channelProperty,
        array $payload,
        OtaChannel $channel,
        string $otaName,
        string $channelName,
        ChannelRevisionMapper $mapper,
    ): Reservation {
        $property = $channelProperty->property;
        $booker = ($this->resolveGuest)($actor, $property, $mapper->guest($payload));
        $source = ($this->ensureOtaBookingSource)($property, $channel, $otaName);
        $unmappedRateNote = $this->unmappedRates->note($channelProperty, $payload, $channelName);
        $notes = implode("\n\n", array_filter([trim((string) ($payload['notes'] ?? '')), $unmappedRateNote], filled(...)));

        $reservation = new Reservation([
            'booker_guest_id' => $booker->id,
            'billing_mode' => BillingMode::MasterPays,
            'external_reference' => filled($payload['unique_id'] ?? null) ? (string) $payload['unique_id'] : null,
            'notes' => $notes === '' ? null : mb_substr($notes, 0, 2000),
        ]);
        $reservation->forceFill([
            'property_id' => $property->id,
            'booking_source_id' => $source->id,
            'reference' => ($this->nextDocumentNumber)($property, DocumentType::Reservation)->reference,
            'short_code' => $this->reservationShortCode->generate($property),
            'status' => ReservationStatus::Confirmed,
            'created_by' => $actor->id,
        ])->save();

        return $reservation;
    }
}
