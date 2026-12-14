<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\BookingEngine\BookingClient;

/**
 * The guest's address for the hold and lookup limits. Only a microsite token may forward `X-Guest-IP`, because we run that
 * server and its value is the guest's. A property token's value is caller-supplied, so it is ignored and the request's own
 * address is used. See SEC-19.
 */
final class GuestAddress
{
    /**
     * The forwarded address when the token type is trusted to send it, otherwise null.
     */
    public function trusted(?string $header, BookingClient $client): ?string
    {
        if (! $client->type->requiresGuestIp()) {
            return null;
        }

        $candidate = $header === null ? null : trim($header);

        return $candidate !== null && filter_var($candidate, FILTER_VALIDATE_IP) !== false ? $candidate : null;
    }

    /**
     * The address a booking-code lookup counts against: the trusted forwarded one, or the caller's own.
     */
    public function forLookup(?string $header, BookingClient $client, string $requestIp): string
    {
        return $this->trusted($header, $client) ?? $requestIp;
    }
}
