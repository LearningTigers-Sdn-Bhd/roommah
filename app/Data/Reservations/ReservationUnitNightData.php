<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationUnitNightData extends Data
{
    public function __construct(
        public int $id,
        public string $date,
        public ?int $roomId,
        public ?string $roomNumber,
        public ?int $bedId,
        public ?string $bedLabel,
        public string $baseAmount,
        public string $extraAmount,
        public string $supplementAmount,
        public string $discountAmount,
        public ?string $overrideAmount,
        public string $amount,
        public bool $isPosted,
    ) {}
}
