<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Models\BookingEngine\BookingClient;
use App\Models\Platform\ApiIdempotencyKey;
use Illuminate\Http\JsonResponse;

/**
 * Keep the first answer to a key, with the fingerprint of the body that produced it.
 */
final class SaveIdempotentResponse
{
    public function __invoke(
        BookingClient $client,
        ?int $propertyId,
        string $key,
        string $path,
        string $method,
        string $fingerprint,
        JsonResponse $response,
    ): void {
        $row = ApiIdempotencyKey::query()
            ->where('booking_client_id', $client->id)
            ->where('key', $key)
            ->where('path', $path)
            ->where('method', $method)
            ->first() ?? new ApiIdempotencyKey(['key' => $key, 'path' => $path, 'method' => $method]);
        $row->booking_client_id = $client->id;
        $row->property_id = $propertyId;
        $row->fingerprint = $fingerprint;
        $row->status = $response->getStatusCode();
        $row->body = (string) $response->getContent();
        $row->created_at = now();
        $row->save();
    }
}
