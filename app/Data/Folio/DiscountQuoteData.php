<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class DiscountQuoteData extends Data
{
    /**
     * @param  list<DiscountQuoteLineData>  $lines
     */
    public function __construct(
        public array $lines,
        public string $subtotal,
        public ?string $amount,
        public ?string $amountRefusal,
        public string $fingerprint,
    ) {}
}
