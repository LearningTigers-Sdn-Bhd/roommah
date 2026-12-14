<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OwnerStatementIndexData extends Data
{
    /**
     * @param  list<array{value: string, label: string, inProgress: bool}>  $months
     * @param  list<OwnerStatementRowData>  $rows
     */
    public function __construct(
        public string $month,
        public string $defaultMonth,
        public array $months,
        public array $rows,
        public string $totalRevenue,
        public string $totalCosts,
        public string $totalOwnerAmount,
        public string $totalOperatorAmount,
        public int $unconfirmedNights,
        public int $costCount,
        public string $currency,
    ) {}
}
