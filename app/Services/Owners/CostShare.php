<?php

declare(strict_types=1);

namespace App\Services\Owners;

use App\Enums\Owners\PropertyCostCategory;
use Brick\Math\BigInteger;

/**
 * What one ownership carries of one property cost in a month, in whole sen.
 */
final readonly class CostShare
{
    public function __construct(
        public int $costId,
        public string $name,
        public PropertyCostCategory $category,
        public BigInteger $cents,
    ) {}
}
