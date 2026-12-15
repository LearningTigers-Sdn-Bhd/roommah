<?php

declare(strict_types=1);

namespace App\Services\BookingEngine;

use App\Models\Catalogues\Tax;
use App\Models\Catalogues\TransactionCode;
use App\Models\Property\Property;
use App\Services\Folio\NightInclusions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What `OnlineStayPrice` reads once for all the offers of a property.
 */
final readonly class OnlinePriceContext
{
    /**
     * @param  Collection<int, Tax>  $taxes  With the ids of their transaction codes.
     * @param  list<int>  $flaggedTaxIds
     */
    public function __construct(
        public Property $property,
        public NightInclusions $rules,
        public ?TransactionCode $roomCode,
        public Collection $taxes,
        public array $flaggedTaxIds,
        public CarbonImmutable $businessDate,
    ) {}
}
