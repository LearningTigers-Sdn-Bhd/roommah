<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Enums\NightAudit\AuditExceptionType;
use App\Enums\NightAudit\AuditStep;
use App\Models\NightAudit\NightAudit;
use App\Models\Reservations\ReservationUnit;

final class RecordAuditException
{
    public function __invoke(NightAudit $audit, AuditStep $step, AuditExceptionType $type, string $code, ?ReservationUnit $unit, ?int $addOnId, ?int $facilityBookingId = null): void
    {
        $audit->exceptions()->create([
            'property_id' => $audit->property_id,
            'step' => $step,
            'type' => $type,
            'message' => self::safeCode($code),
            'reservation_unit_id' => $unit?->id,
            'add_on_id' => $addOnId,
            'facility_booking_id' => $facilityBookingId,
        ]);
    }

    public static function safeCode(string $code): string
    {
        return preg_match('/\A[a-z][a-z0-9_]{0,79}\z/', $code) === 1 ? $code : 'unexpected_error';
    }
}
