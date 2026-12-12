<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationUnitAddOnData extends Data
{
    public function __construct(
        public int $id,
        public int $chargeItemId,
        public string $chargeItemName,
        public ?string $serviceDate,
        public int $quantity,
        public string $unitAmount,
        public string $lineTotal,
        public bool $isPosted,
    ) {}
}
