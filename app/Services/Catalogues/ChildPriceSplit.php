<?php

declare(strict_types=1);

namespace App\Services\Catalogues;

use App\Enums\Catalogues\AgeBandPricing;

/**
 * Splits children on a per-guest charge item into adult-priced children and age-band-priced groups.
 */
final readonly class ChildPriceSplit
{
    /**
     * @param  list<array{age_group_id: int, count: int, pricing: AgeBandPricing, value: string|null}>  $groups
     */
    public function __construct(
        public int $adultChildren,
        public array $groups,
    ) {}
}
