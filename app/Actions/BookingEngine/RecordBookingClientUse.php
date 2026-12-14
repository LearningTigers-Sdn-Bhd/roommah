<?php

declare(strict_types=1);

namespace App\Actions\BookingEngine;

use App\Models\BookingEngine\BookingClient;

/**
 * Record that a client used its token, at most once a minute, so a request does not write every time.
 */
final class RecordBookingClientUse
{
    public function __invoke(BookingClient $client): void
    {
        if ($client->last_used_at !== null && $client->last_used_at->gt(now()->subMinute())) {
            return;
        }

        BookingClient::query()->whereKey($client->id)->update(['last_used_at' => now()]);
    }
}
