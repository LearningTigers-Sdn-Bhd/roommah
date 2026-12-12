<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Carbon\CarbonImmutable;

final readonly class NewAddOnData
{
    public function __construct(
        public int $chargeItemId,
        public ?int $quantity = null,
        public ?string $unitAmount = null,
        public ?CarbonImmutable $serviceDate = null,
    ) {}
}
