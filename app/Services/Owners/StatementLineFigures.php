<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\PropertyCostCategory;
use Carbon\CarbonImmutable;

/**
 * One ownership's figures for the month. Money is a decimal string with two places.
 */
final readonly class StatementLineFigures
{
    /**
     * @param  list<array{name: string, category: PropertyCostCategory, amount: string}>  $costs
     */
    public function __construct(
        public int $ownershipId,
        public int $roomId,
        public string $roomNumber,
        public string $roomTypeName,
        public CarbonImmutable $ownedFrom,
        public CarbonImmutable $ownedTo,
        public int $nights,
        public string $revenue,
        public array $costs,
        public string $costsTotal,
        public string $net,
        public string $sharePercent,
        public string $ownerAmount,
    ) {}
}
