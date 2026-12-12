<?php

declare(strict_types=1);

namespace App\Data\Folio;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class SplitPartData extends Data
{
    public function __construct(
        public int $folioId,
        public string $amount,
    ) {}
}
