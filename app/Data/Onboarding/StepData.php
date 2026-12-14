<?php

declare(strict_types=1);

namespace App\Data\Onboarding;

use App\Enums\Onboarding\Step;
use App\Enums\Onboarding\StepState;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
final class StepData extends Data
{
    /** @param list<string> $settingsRoutes */
    public function __construct(
        public Step $step,
        public string $label,
        public StepState $state,
        public bool $required,
        public bool $skippable,
        public bool $skipped,
        public ?Step $blockedBy,
        public array $settingsRoutes,
    ) {}
}
