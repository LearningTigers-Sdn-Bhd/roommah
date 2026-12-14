<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\BookingEngine\BookingClient;
use App\Models\Platform\ApiIdempotencyKey;
use Illuminate\Http\Request;

/**
 * Finds the stored first answer of an `Idempotency-Key`, and fingerprints a request body so a repeat with another body is
 * refused instead of replayed. See SEC-06.
 */
final class IdempotencyKeys
{
    public const int MAX_KEY_LENGTH = 100;

    public function find(BookingClient $client, string $key, string $path, string $method): ?ApiIdempotencyKey
    {
        return ApiIdempotencyKey::query()
            ->where('booking_client_id', $client->id)
            ->where('key', $key)
            ->where('path', $path)
            ->where('method', $method)
            ->where('created_at', '>', now()->subHours(ApiIdempotencyKey::RETENTION_HOURS))
            ->first();
    }

    /**
     * A stable hash of the parsed body, so key order does not matter and two identical requests share it.
     */
    public function fingerprint(Request $request): string
    {
        $body = $request->input();
        $this->sortKeys($body);

        return hash('sha256', (string) json_encode($body, JSON_INVALID_UTF8_SUBSTITUTE | JSON_PRESERVE_ZERO_FRACTION));
    }

    /**
     * @param  array<array-key, mixed>  $value
     */
    private function sortKeys(array &$value): void
    {
        ksort($value);

        foreach ($value as &$item) {
            if (is_array($item)) {
                $this->sortKeys($item);
            }
        }
    }
}
