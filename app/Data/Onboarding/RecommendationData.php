<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class RecommendationData extends Data
{
    public function __construct(
        public string $key,
        public string $label,
        public string $url,
        public bool $done,
        public bool $dismissed,
    ) {}
}
