<?php

declare(strict_types=1);

namespace App\Enums\Property;

enum MissedArrivalPolicy: string
{
    case MarkNoShow = 'mark_no_show';
    case KeepAsLateArrival = 'keep_as_late_arrival';
}
