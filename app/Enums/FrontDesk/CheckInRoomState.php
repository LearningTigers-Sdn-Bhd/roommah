<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum CheckInRoomState: string
{
    case Assigned = 'assigned';
    case Auto = 'auto';
    case None = 'none';
}
