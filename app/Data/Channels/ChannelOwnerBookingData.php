<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Models\Channels\ChannelBookingRevision;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * Owner-facing saved channel booking row. Never includes raw payloads, Channex IDs, or ingestion errors.
 */
#[TypeScript]
final class ChannelOwnerBookingData extends Data
{
    public function __construct(
        public int $id,
        public string $bookingCode,
        public string $channel,
        public string $kind,
        public string $kindLabel,
        public ?string $guest,
        public ?string $arrival,
        public ?string $departure,
        public int $rooms,
        public int $reservationId,
        public string $reservationReference,
    ) {}

    public static function fromModel(ChannelBookingRevision $revision): self
    {
        $payload = $revision->payload;
        $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $guest = trim(trim((string) ($customer['name'] ?? '')).' '.trim((string) ($customer['surname'] ?? '')));
        $rooms = is_array($payload['rooms'] ?? null) ? $payload['rooms'] : [];
        $firstRoom = is_array($rooms[0] ?? null) ? $rooms[0] : [];

        return new self(
            id: $revision->id,
            bookingCode: (string) ($payload['unique_id'] ?? $payload['ota_reservation_code'] ?? $revision->external_booking_id),
            channel: (string) ($payload['ota_name'] ?? ''),
            kind: $revision->kind->value,
            kindLabel: $revision->kind->label(),
            guest: $guest === '' ? null : $guest,
            arrival: isset($payload['arrival_date']) ? (string) $payload['arrival_date'] : (isset($firstRoom['checkin_date']) ? (string) $firstRoom['checkin_date'] : null),
            departure: isset($payload['departure_date']) ? (string) $payload['departure_date'] : (isset($firstRoom['checkout_date']) ? (string) $firstRoom['checkout_date'] : null),
            rooms: count($rooms),
            reservationId: (int) $revision->reservation_id,
            reservationReference: (string) $revision->reservation?->reference,
        );
    }
}
