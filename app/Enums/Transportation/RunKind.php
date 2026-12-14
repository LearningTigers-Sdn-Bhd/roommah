<?php

declare(strict_types=1);

namespace App\Enums\Transportation;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum RunKind: string
{
    case Guests = 'guests';
    case Job = 'job';
}
