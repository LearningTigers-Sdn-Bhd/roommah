<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One forecast month: bookings so far and the costs already recorded. Never stored, never an issued statement.
 */
#[TypeScript]
final class ForecastMonthData extends Data
{
    public function __construct(
        public string $month,
        public bool $current,
        public int $nights,
        public string $revenue,
        public string $costs,
        public string $net,
        public string $ownerAmount,
    ) {}
}
