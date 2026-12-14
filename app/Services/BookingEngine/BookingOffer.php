<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\Catalogues\RoomRevenuePolicy;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use Brick\Money\Money;

/**
 * One room type on one public rate plan for a stay: one room or one bed, with what is left. `price` is null when
 * `blockedCode` is set. `blockedCode` is stable; `blockedMessage` is safe to show. `roomTotal` is the stay price before tax.
 */
final readonly class BookingOffer
{
    public function __construct(
        public RoomType $roomType,
        public RatePlan $ratePlan,
        public int $roomsLeft,
        public ?OnlinePrice $price,
        public ?RoomRevenuePolicy $cancellationPolicy,
        public ?string $blockedCode = null,
        public ?string $blockedMessage = null,
        public ?Money $roomTotal = null,
    ) {}

    public function isBlocked(): bool
    {
        return $this->blockedCode !== null;
    }
}
