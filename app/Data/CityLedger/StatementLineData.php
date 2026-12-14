<?php

declare(strict_types=1);

namespace App\Data\CityLedger;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StatementLineData extends Data
{
    public function __construct(
        public string $date,
        public string $kind,
        public string $label,
        public string $number,
        public string $description,
        public string $amount,
        public string $balance,
    ) {}
}
