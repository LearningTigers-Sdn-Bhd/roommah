<?php

declare(strict_types=1);

namespace App\Enums\FrontDesk;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum EndedStayChoice: string
{
    case ArrivedLastNight = 'arrived_last_night';
    case ArrivingToday = 'arriving_today';
}
