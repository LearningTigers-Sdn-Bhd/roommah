<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ReservationUnitDetailData extends Data
{
    /**
     * @param  list<int>  $childAges
     * @param  list<ReservationUnitNightData>  $nights
     * @param  list<ReservationUnitAddOnData>  $addOns
     * @param  array{room_id: int, room_number: string|null, date: string, starts_at: string, ends_at: string, hours: int, amount: string}|null  $dayUse
     */
    public function __construct(
        public int $id,
        public int $roomTypeId,
        public string $roomTypeName,
        public string $sellUnit,
        public int $ratePlanId,
        public string $ratePlanName,
        public string $arrivalDate,
        public string $departureDate,
        public string $arrivalTime,
        public string $departureTime,
        public string $stayType,
        public int $adults,
        public int $children,
        public array $childAges,
        public string $status,
        public ?string $assignedLabel,
        public ?string $primaryGuestName,
        public string $unitTotal,
        public array $nights,
        public array $addOns,
        public ?array $dayUse = null,
    ) {}
}
