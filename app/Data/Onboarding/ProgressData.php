<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use App\Enums\Onboarding\Step;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class ProgressData extends Data
{
    /** @param list<StepData> $steps */
    public function __construct(
        public Step $current,
        public int $requiredDone,
        public int $requiredTotal,
        public array $steps,
    ) {}
}
