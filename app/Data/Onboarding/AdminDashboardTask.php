<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class AdminDashboardTask extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public int $count,
        public string $url,
        public ?string $propertyCode = null,
        public ?string $propertyName = null,
        public ?int $daysBehind = null,
    ) {}
}
