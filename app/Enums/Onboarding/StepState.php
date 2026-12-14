<?php

declare(strict_types=1);

namespace App\Enums\Onboarding;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum StepState: string
{
    case Locked = 'locked';
    case NotStarted = 'not_started';
    case InProgress = 'in_progress';
    case Done = 'done';
}
