<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Models\Commissions\CommissionRate;

/**
 * Some suites empty every table in a worker's database, which also removes the migration's rates. Each
 * commission test makes its own rates, so it never depends on what another suite left behind.
 */
final class CommissionRateSeed
{
    public static function ensure(): void
    {
        foreach (['booking_engine' => '10.00', 'channel_manager' => '3.00'] as $service => $rate) {
            CommissionRate::query()->firstOrCreate(['service' => $service, 'effective_from' => '2026-01-01'], ['rate' => $rate]);
        }
    }
}
