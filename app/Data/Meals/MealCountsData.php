<?php

declare(strict_types=1);

namespace App\Data\Meals;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class MealCountsData extends Data
{
    /**
     * @param  list<MealCountRowData>  $rows
     */
    public function __construct(
        public string $from,
        public string $to,
        public array $rows,
    ) {}
}
