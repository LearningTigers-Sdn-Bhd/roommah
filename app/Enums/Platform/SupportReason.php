<?php

declare(strict_types=1);

namespace App\Enums\Platform;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum SupportReason: string
{
    case Onboarding = 'onboarding';
    case Support = 'support';
    case SetupCheck = 'setup_check';
}
