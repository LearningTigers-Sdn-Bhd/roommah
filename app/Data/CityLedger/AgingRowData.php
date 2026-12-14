<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AgingRowData extends Data
{
    public function __construct(
        public ?int $companyId,
        public string $companyName,
        public string $current,
        public string $days1to30,
        public string $days31to60,
        public string $days61to90,
        public string $over90,
        public string $credit,
        public string $total,
    ) {}
}
