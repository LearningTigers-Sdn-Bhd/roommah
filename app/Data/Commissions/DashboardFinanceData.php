<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use Spatie\LaravelData\Data;

final class DashboardFinanceData extends Data
{
    /** @param list<array{month: string, bookingEngine: string, channelManager: string, total: string}> $months */
    public function __construct(
        public readonly string $currency,
        public readonly string $immediatePayable,
        public readonly string $payableOn,
        public readonly array $months,
    ) {}
}
