<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use Brick\Money\Money;

final readonly class PolicyCharge
{
    public function __construct(
        public Money $amount,
        public bool $withinFreeWindow = false,
    ) {}
}
