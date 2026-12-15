<?php

declare(strict_types=1);

namespace App\Actions\Packages;

use App\Actions\Facilities\SaveFacilityBooking;
use App\Features\Facilities;
use App\Models\Rates\RatePlan;
use App\Models\Reservations\Reservation;
use App\Models\User;
use Illuminate\Validation\ValidationException;
use Laravel\Pennant\Feature;

final class BookActivities
{
    public function __construct(private SaveFacilityBooking $save) {}

    /** @param list<int>|null $ids */
    public function __invoke(User $actor, Reservation $stay, RatePlan $plan, ?array $ids): void
    {
        $activities = $plan->activities()->where('property_id', $stay->property_id)
            ->when($ids === null, fn ($q) => $q->where('is_default_selected', true), fn ($q) => $q->whereIn('id', $ids))
            ->with(['facility', 'session'])->orderBy('facility_id')->get();
        abort_if($ids !== null && count($ids) !== $activities->count(), 404);
        if ($activities->isEmpty()) {
            return;
        }
        abort_unless(Feature::for($stay->property)->active(Facilities::class), 404);
        abort_unless($actor->can('facilities.book'), 403);
        $units = $stay->units()->where('property_id', $stay->property_id)->with('childAges')->get();
        foreach ($activities as $activity) {
            $session = $activity->session ?? $activity->facility->sessions()->where('property_id', $stay->property_id)->orderBy('starts_at')->first();
            if (! $session || $session->facility_id !== $activity->facility_id || $session->property_id !== $stay->property_id) {
                throw ValidationException::withMessages(['activity_ids' => __('Set a session for the activity before booking.')]);
            }
            foreach ($units as $unit) {
                $booking = ($this->save)($actor, $stay, $activity->facility, [
                    'reservation_unit_id' => $unit->id, 'booking_date' => $unit->arrival_date->addDays($activity->day_offset)->toDateString(),
                    'starts_at' => $session->starts_at, 'ends_at' => $session->ends_at, 'quantity' => $unit->unitGuestCount(), 'children' => $unit->children,
                ]);
                $booking->forceFill(['included_in_package' => true, 'unit_amount' => null])->save();
                $booking->childAges()->createMany($unit->childAges->map(fn ($child): array => ['age' => $child->age])->all());
            }
        }
    }
}
