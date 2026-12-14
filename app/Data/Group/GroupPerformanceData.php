<?php

declare(strict_types=1);

namespace App\Data\Group;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class GroupPerformanceData extends Data
{
    /**
     * @param  list<array{code: string, name: string, currency: ?string, periods: list<array{period: string, figures: array<string, int|string|null>}>, priorYear: list<array{period: string, figures: array<string, int|string|null>}>, totals: array<string, int|string|null>}>  $properties
     * @param  list<array{currency: string, periods: list<array{period: string, figures: array<string, int|string|null>}>, priorYear: list<array{period: string, figures: array<string, int|string|null>}>, totals: array<string, int|string|null>}>  $currencyTotals
     * @param  list<string>  $excludedProperties
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $properties,
        public array $currencyTotals,
        public array $excludedProperties,
    ) {}
}
