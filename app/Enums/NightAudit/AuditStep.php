<?php

declare(strict_types=1);

namespace App\Enums\NightAudit;

enum AuditStep: string
{
    case ClaimBusinessDate = 'claim_business_date';
    case ResolveMissedArrivals = 'resolve_missed_arrivals';
    case ResolveOverdueDepartures = 'resolve_overdue_departures';
    case PostRoomCharges = 'post_room_charges';
    case PostScheduledAddOns = 'post_scheduled_add_ons';
    case PostFacilityCharges = 'post_facility_charges';
    case UpdateRoomStatuses = 'update_room_statuses';
    case SnapshotStatistics = 'snapshot_statistics';
    case CloseAndOpenNext = 'close_and_open_next';
}
