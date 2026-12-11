<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

final readonly class PolicyChargeInput
{
    /**
     * @param  list<PolicyChargeNight>  $bookedNights
     */
    public function __construct(
        public array $bookedNights,
        public ?Money $currentRate = null,
        public int $daysBeforeArrival = 0,
        public ?CarbonImmutable $newDeparture = null,
    ) {}
}
