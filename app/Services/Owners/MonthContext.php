<?php

declare(strict_types=1);

namespace App\Services\Owners;

use Brick\Math\BigInteger;
use Carbon\CarbonImmutable;

/**
 * Who carries each property cost in one month, for the whole property. Every owner's figures are read from the same
 * context, so one owner or all owners together always give the same sen.
 */
final readonly class MonthContext
{
    /**
     * @param  array<int, list<CostShare>>  $ownerShares  Indexed by ownership ID.
     * @param  array<int, BigInteger>  $operatorCents  The operator's part of each cost, indexed by cost ID.
     * @param  array<int, BigInteger>  $costCents  The whole of each cost that applies, indexed by cost ID.
     */
    public function __construct(
        public CarbonImmutable $month,
        public array $ownerShares,
        public array $operatorCents,
        public array $costCents,
    ) {}

    /**
     * @return list<CostShare>
     */
    public function sharesOf(int $ownershipId): array
    {
        return $this->ownerShares[$ownershipId] ?? [];
    }
}
