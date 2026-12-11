<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use Brick\Money\Money;
use Carbon\CarbonImmutable;

final readonly class PolicyChargeNight
{
    public function __construct(
        public CarbonImmutable $date,
        public Money $amount,
    ) {}
}
