<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\OwnerRevenueBase;

/**
 * What every owner of a property shares in one month: the revenue base and who carries each cost. It is read once and
 * passed to every owner's calculation, so a list of many owners does not read it again for each owner.
 */
final readonly class StatementContext
{
    public function __construct(
        public OwnerRevenueBase $base,
        public MonthContext $costs,
    ) {}
}
