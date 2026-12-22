<?php

declare(strict_types=1);

namespace App\Data\Guests;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One stay on the guest page. `spend` is null when the guest is not the primary guest, so a shared room counts once.
 */
#[TypeScript]
final class GuestStayData extends Data
{
    public function __construct(
        public int $unitId,
        public int $reservationId,
        public string $reference,
        public string $arrivalDate,
        public string $departureDate,
        public bool $isDayUse,
        public string $status,
        public string $statusLabel,
        public bool $isInHouse,
        public bool $isCheckedOut,
        public string $room,
        public ?string $source,
        public ?string $sourceKind,
        public int $nights,
        public bool $isPrimary,
        public ?string $spend,
    ) {}
}
