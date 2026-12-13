<?php

declare(strict_types=1);

namespace App\Services\FrontDesk\Performance;

use Brick\Math\BigDecimal;

/**
 * Immutable daily statistical snapshot for Occupancy, ADR, and RevPAR calculations.
 * Distinguishes total sold units (including complimentary) from paid sold units (ADR denominator).
 */
final readonly class DailyStatRow
{
    public function __construct(
        public string $date,
        public int $availableUnits,
        public int $soldUnits,
        public int $paidSoldUnits,
        public BigDecimal $roomRevenue,
    ) {}
}
