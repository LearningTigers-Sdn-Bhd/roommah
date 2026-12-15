<?php

declare(strict_types=1);

namespace App\Actions\NightAudit;

use App\Actions\Facilities\PostFacilityBooking;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\NightAudit\AuditExceptionType;
use App\Exceptions\ActionRefused;
use App\Features\Facilities;
use App\Models\Facilities\FacilityBooking;
use App\Models\NightAudit\NightAudit;
use App\Models\NightAudit\NightAuditStep;
use App\Services\NightAudit\AuditOwnership;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

/**
 * Posts every Tentative or Confirmed priced booking dated on or before the business date that has no `facility:{id}`
 * line yet. An earlier date catches up a booking a skipped audit missed. Each booking is its own transaction, and a
 * refusal (a Tentative booking, a closed folio) becomes a `Facility` exception linked to the booking.
 */
final class PostAuditFacilityCharges
{
    public function __construct(
        private readonly PostFacilityBooking $post,
        private readonly RecordAuditException $recordException,
    ) {}

    public function __invoke(NightAudit $audit, AuditOwnership $owner, NightAuditStep $step, CarbonImmutable $date): void
    {
        if (! Feature::for($audit->property)->active(Facilities::class)) {
            return;
        }

        $bookings = FacilityBooking::query()
            ->where('property_id', $audit->property_id)
            ->where('booking_date', '<=', $date->toDateString())
            ->whereIn('status', [FacilityBookingStatus::Tentative->value, FacilityBookingStatus::Confirmed->value])
            ->whereNotNull('unit_amount')
            ->where('included_in_package', false)
            ->whereNotExists(static fn ($lines) => $lines->selectRaw('1')->from('folio_lines')
                ->whereColumn('folio_lines.property_id', 'facility_bookings.property_id')
                ->whereRaw("folio_lines.idempotency_key = 'facility:' || facility_bookings.id"))
            ->where('id', '>', $step->cursor_id ?? 0);

        foreach ($bookings->lazyById(100) as $booking) {
            DB::transaction(function () use ($audit, $owner, $step, $booking): void {
                $owner->lockForAudit($audit);
                $refusal = $this->postOne($owner, $booking);

                if ($refusal === null) {
                    $step->processed_count++;
                } else {
                    ($this->recordException)($audit, $step->step, AuditExceptionType::Facility, $refusal, null, null, $booking->id);
                    $step->failed_count++;
                }

                $step->update(['cursor_id' => $booking->id]);
            });
        }
    }

    private function postOne(AuditOwnership $owner, FacilityBooking $booking): ?string
    {
        try {
            DB::transaction(fn () => ($this->post)(null, $booking, $owner));

            return null;
        } catch (ActionRefused $exception) {
            if ($exception->errorCode === 'stale_audit' || $exception->status >= 500) {
                throw $exception;
            }

            return $exception->errorCode;
        }
    }
}
