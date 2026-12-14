<?php

declare(strict_types=1);

namespace App\Data\Owners;

use App\Enums\Owners\OwnerNightState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class OwnerCalendarCellData extends Data
{
    public function __construct(
        public string $date,
        public OwnerNightState $state,
    ) {}
}
