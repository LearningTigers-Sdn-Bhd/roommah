<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Actions\Folio\PostFolioCharge;
use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Folio\FolioStatus;
use App\Events\Facilities\FacilityBookingPosted;
use App\Exceptions\ActionRefused;
use App\Features\Facilities;
use App\Models\Facilities\FacilityBooking;
use App\Models\Folio\Folio;
use App\Models\Folio\FolioLine;
use App\Models\User;
use App\Services\Catalogues\TaxCalculator;
use App\Services\Folio\Contracts\AuditingDate;
use App\Services\Folio\OpenBusinessDate;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

final class PostFacilityBooking
{
    public function __construct(
        private readonly OpenBusinessDate $dates,
        private readonly TaxCalculator $taxes,
        private readonly PostFolioCharge $post,
    ) {}

    public function __invoke(?User $actor, FacilityBooking $booking, ?AuditingDate $audit = null): FolioLine
    {
        return DB::transaction(function () use ($actor, $booking, $audit): FolioLine {
            $booking = FacilityBooking::query()->where('property_id', $booking->property_id)
                ->with(['property.settings', 'facility.chargeItem.transactionCode', 'reservation.booker'])
                ->lockForUpdate()->findOrFail($booking->id);
            $key = 'facility:'.$booking->id;
            if (! Feature::for($booking->property)->active(Facilities::class)) {
                throw ActionRefused::because(__('Facilities is not enabled.'), 'facilities_off', 404);
            }
            $existing = FolioLine::query()->where('property_id', $booking->property_id)->where('idempotency_key', $key)->first();
            if ($existing !== null) {
                return $existing;
            }
            if ($booking->status === FacilityBookingStatus::Tentative) {
                throw ActionRefused::because(__('Confirm the booking before posting it.'), 'facility_booking_tentative');
            }
            if ($booking->status !== FacilityBookingStatus::Confirmed || $booking->unit_amount === null || $booking->included_in_package) {
                throw ActionRefused::because(__('Only a confirmed booking with a price can be posted.'), 'facility_not_postable');
            }
            $date = $this->dates->lockForProperty($booking->property_id, $audit)?->toDateString();
            if ($date === null) {
                throw ActionRefused::because(__('Open the business date before posting this charge.'), 'no_business_date');
            }
            $folio = Folio::query()->where('property_id', $booking->property_id)->with('payerGuest')->lockForUpdate()->findOrFail($booking->folio_id);
            if ($folio->status !== FolioStatus::Open) {
                throw ActionRefused::because(__('Reopen the booking’s folio before posting.'), 'folio_not_open');
            }

            return $this->write($actor, $booking, $folio, $date, $key, $audit);
        }, 3);
    }

    private function write(?User $actor, FacilityBooking $booking, Folio $folio, string $date, string $key, ?AuditingDate $audit): FolioLine
    {
        $facility = $booking->facility;
        $property = $booking->property;
        $code = $facility->chargeItem->transactionCode;
        $quantity = $booking->tour_rate_plan_id === null
            ? $booking->rate_basis->quantity($booking->starts_at, $booking->ends_at, $booking->quantity, $booking->booked_by, $booking->private) : 1;
        $unitAmount = Money::of((string) $booking->unit_amount, $property->settings->currency);
        $tax = $this->taxes->calculate($property, $code, $unitAmount->multipliedBy($quantity), (string) $quantity,
            $folio->payerGuest->nationality_code ?? $booking->reservation?->booker?->nationality_code);
        if (! $tax->isCalculated()) {
            throw ActionRefused::because(__('Check the folio payer and its tax settings before posting.'), $tax->refusalReason ?? 'facility_tax_refused');
        }
        $service = $booking->booking_date->toDateString();
        $description = $facility->name.' · '.substr($booking->starts_at, 0, 5).'–'.substr($booking->ends_at, 0, 5);
        if ($service > $date) {
            $description .= ' · '.$service;
        }

        $line = ($this->post)($actor, $folio, $code, $description, $quantity, $unitAmount, $tax, $key, $date,
            source: $booking, serviceDate: min($date, $service), audit: $audit)[0];
        FacilityBookingPosted::dispatch($booking->property_id, $booking->id, $actor?->id);

        return $line;
    }
}
