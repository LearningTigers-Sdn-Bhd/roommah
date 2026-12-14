<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CommissionTotalsData extends Data
{
    public function __construct(
        public readonly string $currency,
        public readonly string $cashLiability,
        public readonly string $immediatePayable,
        public readonly string $payableOn,
        public readonly string $owedToRoommah,
        public readonly int $propertiesOwing,
    ) {}
}
