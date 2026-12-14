<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StatementCostData extends Data
{
    public function __construct(
        public string $name,
        public string $category,
        public string $amount,
    ) {}
}
