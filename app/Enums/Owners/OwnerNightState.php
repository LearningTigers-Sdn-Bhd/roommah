<?php

declare(strict_types=1);

namespace App\Enums\Owners;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One calendar cell of an owner's unit. `OwnerStay` is a block with the reason owner use, `Blocked` any other reason.
 */
#[TypeScript]
enum OwnerNightState: string
{
    case Booked = 'booked';
    case Free = 'free';
    case OwnerStay = 'owner_stay';
    case Blocked = 'blocked';
    case NotOwned = 'not_owned';
}
