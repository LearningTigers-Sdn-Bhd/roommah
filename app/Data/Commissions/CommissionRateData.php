<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use App\Enums\Commissions\CommissionService;
use Spatie\LaravelData\Data;

final class CommissionRateData extends Data
{
    /** @param  array{value: string, label: string, tone: string}  $status */
    public function __construct(
        public int $id,
        public CommissionService $service,
        public string $serviceLabel,
        public string $rate,
        public string $effectiveFrom,
        public array $status,
    ) {}
}
