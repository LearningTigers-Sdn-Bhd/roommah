<?php

declare(strict_types=1);

namespace App\Data\Rates;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanSavedPricesData extends Data
{
    /**
     * @param  list<string>  $dates
     * @param  list<RateCalendarRoomTypeData>  $roomTypes
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $dates,
        public array $roomTypes,
    ) {}
}
