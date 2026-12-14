<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OwnerDashboardStatsData extends Data
{
    public function __construct(
        public int $nightsBookedThisMonth,
        public ?int $occupancyPercentThisMonth,
        public int $arrivalsNext7Days,
        public ?string $amountThisMonth,
    ) {}
}
