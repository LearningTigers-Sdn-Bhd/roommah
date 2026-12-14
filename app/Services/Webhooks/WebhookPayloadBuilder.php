<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

use App\Enums\Webhooks\WebhookEvent;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;

/**
 * The body every endpoint receives. Only the agreed fields: no identity numbers, passport details or door PINs.
 * The keys are part of the contract: a key is never renamed or removed within version 1.
 */
final class WebhookPayloadBuilder
{
    /** Roommah's stays are in Malaysia. Read from the property when properties carry their own zone. */
    private const string TIME_ZONE = 'Asia/Kuala_Lumpur';

    /**
     * @param  array<string, mixed>  $data
     * @return array{id: string, event: string, version: int, occurred_at: string, test: bool, property: array{code: string, name: string, timezone: string}|null, data: array<string, mixed>}
     */
    public function build(WebhookEvent $event, string $eventId, ?Property $property, array $data, bool $test, ?CarbonImmutable $occurredAt = null): array
    {
        return [
            'id' => $eventId,
            'event' => $event->value,
            'version' => 1,
            'occurred_at' => ($occurredAt ?? CarbonImmutable::now(self::TIME_ZONE))->setTimezone(self::TIME_ZONE)->toIso8601String(),
            'test' => $test,
            'property' => $property === null ? null : [
                'code' => (string) $property->code,
                'name' => (string) $property->name,
                'timezone' => self::TIME_ZONE,
            ],
            'data' => $data,
        ];
    }
}
