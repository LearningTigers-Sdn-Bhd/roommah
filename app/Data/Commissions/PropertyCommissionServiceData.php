<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use App\Enums\Commissions\CommissionService;
use Spatie\LaravelData\Data;

final class PropertyCommissionServiceData extends Data
{
    public function __construct(
        public CommissionService $service,
        public string $label,
        public ?string $rate,
        public ?PropertyCommissionPeriodData $period,
    ) {}
}
