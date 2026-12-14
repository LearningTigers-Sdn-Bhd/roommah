<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\OwnerRevenueBase;
use Carbon\CarbonImmutable;

/**
 * An owner's month. The totals are sums of the lines, never recalculated. Owner amount plus operator amount is the net.
 */
final readonly class StatementFigures
{
    /**
     * @param  list<StatementLineFigures>  $lines
     */
    public function __construct(
        public CarbonImmutable $month,
        public OwnerRevenueBase $revenueBase,
        public array $lines,
        public string $revenue,
        public string $costs,
        public string $net,
        public string $ownerAmount,
        public string $operatorAmount,
    ) {}
}
