<?php

declare(strict_types=1);

namespace App\Data\Owners;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * A property the owner may open: its code and name, and how many units the owner holds there.
 */
#[TypeScript]
final class OwnerPropertyData extends Data
{
    public function __construct(
        public string $code,
        public string $name,
        public int $unitCount,
    ) {}
}
