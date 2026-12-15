<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ArPaymentRowData extends Data
{
    /** @param list<array{id:int, invoiceId:int, number:string, amount:string}> $allocations */
    public function __construct(
        public int $id,
        public string $receiptNumber,
        public string $receivedOn,
        public string $method,
        public ?string $reference,
        public string $amount,
        public string $unallocated,
        public bool $voided,
        public string $statusLabel,
        public array $allocations,
    ) {}
}
