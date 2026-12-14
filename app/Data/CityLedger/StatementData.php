<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StatementData extends Data
{
    /**
     * @param  list<StatementLineData>  $lines
     */
    public function __construct(
        public int $companyId,
        public string $companyName,
        public string $from,
        public string $to,
        public string $openingBalance,
        public array $lines,
        public string $closingBalance,
        public AgingRowData $aging,
    ) {}
}
