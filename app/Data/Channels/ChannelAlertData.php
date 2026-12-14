<?php

declare(strict_types=1);

namespace App\Data\Channels;

use App\Models\Channels\ChannelAlert;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ChannelAlertData extends Data
{
    public function __construct(
        public int $id,
        public string $event,
        public string $eventLabel,
        public string $eventTone,
        public ?string $bookingId,
        public ?string $detail,
        public string $createdAt,
    ) {}

    public static function fromModel(ChannelAlert $alert): self
    {
        $payload = $alert->payload;
        $detail = match (true) {
            isset($payload['message']) => (string) $payload['message'],
            isset($payload['channel_name']) => trim((string) $payload['channel_name'].' '.(string) ($payload['error_type'] ?? '')),
            isset($payload['booking_unique_id']) => (string) $payload['booking_unique_id'],
            default => null,
        };

        return new self(
            id: $alert->id,
            event: $alert->event->value,
            eventLabel: $alert->event->label(),
            eventTone: $alert->event->tone(),
            bookingId: $alert->external_booking_id,
            detail: $detail === '' ? null : $detail,
            createdAt: $alert->created_at->toIso8601String(),
        );
    }
}
