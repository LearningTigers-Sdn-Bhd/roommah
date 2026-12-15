<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Carbon\CarbonInterface;

/**
 * Input to RateQuoteService::quote(). Departure is the check-out date (exclusive).
 */
final readonly class RateQuoteRequest
{
    /**
     * @param  list<int>  $childAges
     */
    public function __construct(
        public RatePlan $ratePlan,
        public RoomType $roomType,
        public CarbonInterface $arrival,
        public CarbonInterface $departure,
        public int $adults,
        public array $childAges = [],
        public int $beds = 1,
        public ?int $partyPax = null,
    ) {}
}
