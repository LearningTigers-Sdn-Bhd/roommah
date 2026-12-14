<?php

declare(strict_types=1);

namespace App\Services\Webhooks;

/**
 * Signs each try with the endpoint's current secret: HMAC-SHA256 over "{timestamp}.{body}".
 */
final class WebhookSigner
{
    public const string SIGNATURE_HEADER = 'Roommah-Signature';

    public const string TIMESTAMP_HEADER = 'Roommah-Timestamp';

    public const string EVENT_HEADER = 'Roommah-Event';

    public const string DELIVERY_HEADER = 'Roommah-Delivery';

    /** @return array<string, string> */
    public function headers(string $secret, string $body, string $event, string $eventId, int $timestamp): array
    {
        return [
            self::TIMESTAMP_HEADER => (string) $timestamp,
            self::SIGNATURE_HEADER => 'v1='.hash_hmac('sha256', $timestamp.'.'.$body, $secret),
            self::EVENT_HEADER => $event,
            self::DELIVERY_HEADER => $eventId,
        ];
    }
}
