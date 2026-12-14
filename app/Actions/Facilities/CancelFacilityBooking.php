<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Actions\Folio\PostingResult;
use App\Actions\Folio\ReverseLine;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Exceptions\ActionRefused;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\FolioLine;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CancelFacilityBooking
{
    public function __construct(private readonly ReverseLine $reverse) {}

    public function __invoke(?User $actor, FacilityBooking $booking): void
    {
        DB::transaction(function () use ($actor, $booking): void {
            $booking = FacilityBooking::query()->where('property_id', $booking->property_id)->lockForUpdate()->findOrFail($booking->id);
            if ($booking->status === FacilityBookingStatus::Cancelled) {
                return;
            }
            $line = FolioLine::query()->where('property_id', $booking->property_id)->where('idempotency_key', 'facility:'.$booking->id)->first();
            if ($line !== null) {
                $result = ($this->reverse)($actor, $line);
                if ($result->isRefused() && $result->refusal !== PostingResult::REFUSAL_ALREADY_REVERSED) {
                    throw ActionRefused::because(__('Cannot reverse this booking charge. Reopen its folio and check the business date.'), (string) $result->refusal);
                }
            }
            $booking->forceFill(['status' => FacilityBookingStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => $actor?->id])->save();
            activity()->performedOn($booking)->causedBy($actor)->event('facility_booking.cancelled')
                ->withProperties(['reservation_id' => $booking->reservation_id, 'facility_id' => $booking->facility_id])
                ->tap(static function (Activity $activity) use ($booking): void {
                    $activity->property_id = $booking->property_id;
                })->log('Facility booking cancelled');
        }, 3);
    }
}
