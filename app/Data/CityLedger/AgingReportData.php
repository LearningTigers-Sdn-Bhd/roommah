<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AgingReportData extends Data
{
    /**
     * @param  list<AgingRowData>  $rows
     */
    public function __construct(
        public string $asAt,
        public array $rows,
        public AgingRowData $totals,
    ) {}
}
