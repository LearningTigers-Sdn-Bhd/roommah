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
        /** @var array<int|string, array<string, array{sold:int,units:int,open:int,percent:int}>> */
        public array $inventory,
        /** @var array<int,list<array{name:string,quantity:int,unit:string}>> */
        public array $inclusions,
    ) {}
}
