<?php

declare(strict_types=1);

namespace App\Data\FrontDesk;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class UnitPendingLineData extends Data
{
    public function __construct(
        public string $description,
        public string $amount,
        public int $level = 0,
    ) {}
}
