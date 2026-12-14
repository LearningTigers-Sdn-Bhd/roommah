<?php

declare(strict_types=1);

namespace App\Enums\NightAudit;

enum AuditTrigger: string
{
    case Scheduled = 'scheduled';
    case Manual = 'manual';
}
