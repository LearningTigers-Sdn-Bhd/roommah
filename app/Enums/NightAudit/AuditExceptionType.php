<?php

declare(strict_types=1);

namespace App\Enums\NightAudit;

enum AuditExceptionType: string
{
    case MissedArrival = 'missed_arrival';
    case OverdueDeparture = 'overdue_departure';
    case RoomCharge = 'room_charge';
    case AddOn = 'add_on';
    case Facility = 'facility';
    case UnexpectedError = 'unexpected_error';
}
