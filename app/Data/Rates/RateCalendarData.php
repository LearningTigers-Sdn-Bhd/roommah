<?php

declare(strict_types=1);

namespace App\Data\Rates;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RateCalendarData extends Data
{
    /**
     * @param  list<string>  $dates
     * @param  list<RateCalendarRoomTypeData>  $roomTypes
     * @param  list<RateCalendarEndingData>  $ending
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $dates,
        public array $roomTypes,
        public array $ending,
    ) {}
}
