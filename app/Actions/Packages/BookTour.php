<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Actions\Events\SaveEventFacilityBooking;
use App\Actions\Facilities\SaveFacilityBooking;
use App\Models\Events\Event;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBooking;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\User;
use App\Services\Rates\CompanyRateAccess;
use App\Services\Rates\RateQuoteService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BookTour
{
    public function __construct(private SaveFacilityBooking $save, private SaveEventFacilityBooking $event, private RateQuoteService $rates, private CompanyRateAccess $access) {}

    /** @param array<string,mixed> $data */
    public function __invoke(User $actor, Property $property, array $data): FacilityBooking
    {
        return DB::transaction(function () use ($actor, $property, $data): FacilityBooking {
            $event = isset($data['event_id']);
            abort_unless($actor->can($event ? 'events.manage' : 'reservations.manage'), 403);
            $owner = $event ? Event::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail((int) $data['event_id']) :
                Reservation::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail((int) $data['reservation_id']);
            $plan = RatePlan::query()->where('property_id', $property->id)->active()->where('fixed_nights', 0)->lockForUpdate()->findOrFail((int) $data['rate_plan_id']);
            abort_unless($this->access->deskAllows($plan, $owner instanceof Event ? $owner->payer_company_id : $owner->company_id), 404);
            $facility = Facility::query()->where('property_id', $property->id)->findOrFail($plan->tour_facility_id);
            $ages = array_values(array_map('intval', $data['child_ages'] ?? []));
            $quote = $this->rates->dayTour($plan, CarbonImmutable::parse($data['booking_date']), (int) $data['adults'], $ages);
            if (! $quote->total) {
                throw ValidationException::withMessages(['booking_date' => __('No tour price. Check the date and guest ages.')]);
            }
            $input = [...$data, 'quantity' => (int) $data['adults'] + count($ages), 'children' => count($ages), 'unit_amount' => (string) $quote->total->getAmount()];
            $booking = $owner instanceof Event ? ($this->event)($actor, $owner, $facility, $input) : ($this->save)($actor, $owner, $facility, $input);
            $booking->forceFill(['tour_rate_plan_id' => $plan->id, 'unit_amount' => $input['unit_amount'], 'children' => count($ages)])->save();
            $booking->childAges()->createMany(array_map(fn (int $age): array => ['age' => $age], $ages));

            return $booking;
        }, 3);
    }
}
