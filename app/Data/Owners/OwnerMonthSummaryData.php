<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OwnerMonthSummaryData extends Data
{
    public function __construct(
        public string $month,
        public int $nightsOwned,
        public int $nightsBlocked,
        public int $nightsBooked,
        public ?int $occupancyPercent,
        public ?string $amount,
    ) {}
}
