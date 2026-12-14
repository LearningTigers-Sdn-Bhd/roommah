<?php

declare(strict_types=1);

namespace App\Enums\Onboarding;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum GoLiveDecision: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';
}
