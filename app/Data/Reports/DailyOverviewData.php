<?php

declare(strict_types=1);

namespace App\Data\Reports;

use Spatie\LaravelData\Data;

/**
 * The cards of Daily report › Overview: revenue accrual and cashier activity for the dates.
 */
final class DailyOverviewData extends Data
{
    public function __construct(
        public int $bookings,
        public string $charges,
        public string $adjustments,
        public string $net,
        public int $movements,
        public string $collected,
        public string $refunded,
        public string $netAtDesk,
        public string $from,
        public string $to,
        public string $currency,
    ) {}
}
