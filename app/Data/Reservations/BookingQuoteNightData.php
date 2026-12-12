<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BookingQuoteNightData extends Data
{
    public function __construct(
        public string $date,
        public string $base,
        public string $extra,
        public string $supplement,
        public string $discount,
        public string $amount,
    ) {}
}
