<?php

declare(strict_types=1);

namespace App\Listeners\NightAudit;

use App\Enums\NightAudit\AuditExceptionType;
use App\Events\Facilities\FacilityBookingPosted;
use App\Models\NightAudit\NightAuditException;

/**
 * Clears the open `Facility` exceptions of a booking once its charge is posted, so the readiness panel stops listing it.
 */
final class ResolveFacilityBookingExceptions
{
    public function handle(FacilityBookingPosted $event): void
    {
        NightAuditException::query()
            ->where('property_id', $event->propertyId)
            ->where('type', AuditExceptionType::Facility->value)
            ->where('facility_booking_id', $event->facilityBookingId)
            ->open()
            ->update(['resolved_at' => now(), 'resolved_by' => $event->actorId, 'updated_at' => now()]);
    }
}
