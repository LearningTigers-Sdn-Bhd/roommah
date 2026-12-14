<?php

declare(strict_types=1);

namespace App\Enums\NightAudit;

enum AuditFix: string
{
    case Assign = 'assign';
    case NoShow = 'no-show';
    case ExtendOneNight = 'extend';
}
