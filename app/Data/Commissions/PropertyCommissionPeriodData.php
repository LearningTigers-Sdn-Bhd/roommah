<?php

declare(strict_types=1);

namespace App\Data\Commissions;

use App\Enums\Commissions\CommissionService;
use App\Models\Commissions\PropertyCommissionPeriod;
use Spatie\LaravelData\Data;

final class PropertyCommissionPeriodData extends Data
{
    public function __construct(
        public int $id,
        public CommissionService $service,
        public string $serviceLabel,
        public string $startsOn,
        public ?string $endsOn,
        public bool $hasStarted,
        public ?string $createdBy,
    ) {}

    public static function fromPeriod(PropertyCommissionPeriod $period, string $today, string $label): self
    {
        $startsOn = $period->starts_on->toDateString();

        return new self($period->id, $period->service, $label, $startsOn, $period->ends_on?->toDateString(), $startsOn <= $today, $period->creator?->name);
    }
}
