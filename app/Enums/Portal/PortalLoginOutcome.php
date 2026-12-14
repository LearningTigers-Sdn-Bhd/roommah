<?php

declare(strict_types=1);

namespace App\Enums\Portal;

enum PortalLoginOutcome: string
{
    case Unchanged = 'unchanged';
    case Removed = 'removed';
    case Invited = 'invited';
    case Refused = 'refused';
}
