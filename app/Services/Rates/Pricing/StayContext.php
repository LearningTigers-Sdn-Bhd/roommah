<?php

declare(strict_types=1);

namespace App\Services\Rates\Pricing;

use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;

/**
 * Normalized stay inputs passed to pricing strategies (child ages already mapped to age groups).
 */
final readonly class StayContext
{
    /**
     * @param  list<int>  $childAgeGroupIds
     */
    public function __construct(
        public RatePlan $ratePlan,
        public RoomType $roomType,
        public int $adults,
        public array $childAgeGroupIds,
        public int $beds,
        public string $currency,
        public bool $sharesWithChild = false,
        public int $partyPax = 1,
    ) {}
}
