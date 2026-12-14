<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AdminSearchHit extends Data
{
    public function __construct(
        public string $kind,
        public string $label,
        public string $propertyCode,
        public string $propertyName,
        public string $url,
    ) {}
}
