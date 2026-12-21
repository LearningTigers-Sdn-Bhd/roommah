<?php

declare(strict_types=1);

namespace App\Enums\Housekeeping;

use Spatie\TypeScriptTransformer\Attributes\TypeScript;

#[TypeScript]
enum HousekeepingBulkAction: string
{
    case MarkClean = 'mark_clean';
    case MarkDirty = 'mark_dirty';
    case MarkInspected = 'mark_inspected';
    case Assign = 'assign';
    case SetPriority = 'set_priority';
    case ClearPriority = 'clear_priority';
    case AddRemark = 'add_remark';
    case NeedsMaintenance = 'needs_maintenance';
}
