<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use App\Enums\Reservations\StayType;
use App\Services\Rates\Pricing\NightPrice;
use Carbon\CarbonImmutable;

final class NewUnitData
{
    /**
     * @param  list<NightPrice>|null  $packageNights  Server-priced itinerary nights.
     * @param  list<int>  $childAges
     * @param  list<NewAddOnData>  $addOns
     * @param  list<int>  $declinedAutoAddOns
     */
    public function __construct(
        public int $roomTypeId,
        public int $ratePlanId,
        public CarbonImmutable $arrivalDate,
        public CarbonImmutable $departureDate,
        public ?string $arrivalTime = null,
        public ?string $departureTime = null,
        public StayType $stayType = StayType::Overnight,
        public ?string $startTime = null,
        public ?int $hours = null,
        public ?int $roomId = null,
        public int $adults = 1,
        public array $childAges = [],
        public int $beds = 1,
        public ?int $discountId = null,
        public ?string $overrideTotal = null,
        public ?string $overrideReason = null,
        public ?string $restrictionOverrideReason = null,
        public array $addOns = [],
        public array $declinedAutoAddOns = [],
        public bool $lateArrivalExpected = false,
        public ?int $wholeRoomId = null,
        public bool $pastStayImport = false,
        public ?array $packageNights = null,
    ) {}
}
