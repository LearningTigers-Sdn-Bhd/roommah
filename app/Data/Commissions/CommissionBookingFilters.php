<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use App\Enums\Commissions\CommissionPeriod;
use App\Enums\Commissions\CommissionService;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class CommissionBookingFilters extends Data
{
    public function __construct(
        public readonly CommissionPeriod $period,
        public readonly string $date,
        public readonly string $from,
        public readonly string $to,
        public readonly ?int $propertyId,
        public readonly ?CommissionService $service,
        public readonly ?string $search,
    ) {}
}
