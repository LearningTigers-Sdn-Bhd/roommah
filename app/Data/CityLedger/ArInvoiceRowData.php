<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ArInvoiceRowData extends Data
{
    public function __construct(
        public int $id,
        public string $number,
        public string $type,
        public string $typeLabel,
        public int $companyId,
        public string $companyName,
        public string $issuedOn,
        public ?string $dueOn,
        public string $amount,
        public ?string $balance,
        public string $status,
        public string $statusLabel,
        public bool $overdue,
    ) {}
}
