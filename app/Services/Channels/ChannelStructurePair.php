<?php

declare(strict_types=1);

namespace App\Services\Channels;

use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;

/**
 * One room type and rate plan pair with its capability answer.
 */
final readonly class ChannelStructurePair
{
    public function __construct(
        public RoomType $roomType,
        public RatePlan $ratePlan,
        public ChannelCapabilityResult $result,
    ) {}
}
