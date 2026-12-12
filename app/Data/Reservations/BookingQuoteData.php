<?php

declare(strict_types=1);

namespace App\Data\Reservations;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class BookingQuoteData extends Data
{
    /**
     * @param  list<BookingQuoteNightData>  $nights
     * @param  list<string>  $violations
     * @param  array<string, string>  $errors
     */
    public function __construct(
        public array $nights,
        public string $unitTotal,
        public string $lineTotal,
        public string $addOnsTotal,
        public bool $isOverridden,
        public int $beds,
        public array $violations,
        public int $available,
        public array $errors,
    ) {}

    /**
     * @param  array<string, string>  $errors
     */
    public static function refused(array $errors, int $beds = 1): self
    {
        return new self(
            nights: [],
            unitTotal: '0.00',
            lineTotal: '0.00',
            addOnsTotal: '0.00',
            isOverridden: false,
            beds: $beds,
            violations: [],
            available: 0,
            errors: $errors,
        );
    }
}
