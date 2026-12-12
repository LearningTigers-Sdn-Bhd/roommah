<?php

declare(strict_types=1);

namespace App\Data\Rates;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RatePlanDerivationPreviewRowData extends Data
{
    public function __construct(
        public int $roomTypeId,
        public string $name,
        public ?string $parentAmount,
        public ?string $derivedAmount,
    ) {}
}
