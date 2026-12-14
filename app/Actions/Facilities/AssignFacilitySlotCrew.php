<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Enums\Facilities\FacilityBookingStatus;
use App\Enums\Facilities\FacilityKind;
use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilityBoat;
use App\Models\Facilities\FacilityBooking;
use App\Models\Facilities\FacilityGuide;
use App\Models\Facilities\FacilitySession;
use App\Models\Facilities\FacilitySlotCrew;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AssignFacilitySlotCrew
{
    /** @param array{facility_guide_id: ?int, facility_boatman_id: ?int, facility_boat_id: ?int} $picks */
    public function __invoke(User $actor, Facility $facility, string $date, string $startsAt, string $endsAt, array $picks): void
    {
        DB::transaction(function () use ($actor, $facility, $date, $startsAt, $endsAt, $picks): void {
            $facility = Facility::query()->where('property_id', $facility->property_id)->lockForUpdate()->findOrFail($facility->id);
            $times = ['starts_at' => $startsAt.':00', 'ends_at' => $endsAt.':00'];
            if ($facility->kind !== FacilityKind::Activity || ! $this->hasSlot($facility, $date, $times)) {
                throw ValidationException::withMessages(['starts_at' => __('This activity has no slot at those times on that date. Reload and pick a current slot.')]);
            }

            $key = ['property_id' => $facility->property_id, 'facility_id' => $facility->id, 'slot_date' => $date, ...$times];
            $crew = FacilitySlotCrew::query()->where($key)->first();
            $this->validateCrew($facility->property_id, $picks, $crew);

            if (array_filter($picks) === []) {
                if ($crew === null) {
                    return;
                }
                $crew->delete();
            } else {
                $crew ??= new FacilitySlotCrew;
                $crew->forceFill([...$key, ...$picks]);
                if (! $crew->isDirty()) {
                    return;
                }
                $crew->save();
            }

            activity()->performedOn($facility)->causedBy($actor)->event('facility.slot_crew_assigned')
                ->withProperties([...$key, ...$picks])
                ->tap(static function (Activity $activity) use ($facility): void {
                    $activity->property_id = $facility->property_id;
                })->log('Activity slot crew updated');
        });
    }

    /** @param array{starts_at: string, ends_at: string} $times */
    private function hasSlot(Facility $facility, string $date, array $times): bool
    {
        $key = ['property_id' => $facility->property_id, 'facility_id' => $facility->id, ...$times];

        return ($facility->active && FacilitySession::query()->where($key)->exists())
            || FacilityBooking::query()->where($key)->where('booking_date', $date)
                ->whereIn('status', [FacilityBookingStatus::Tentative, FacilityBookingStatus::Confirmed])->exists();
    }

    /** @param array{facility_guide_id: ?int, facility_boatman_id: ?int, facility_boat_id: ?int} $picks */
    private function validateCrew(int $propertyId, array $picks, ?FacilitySlotCrew $crew): void
    {
        $guideId = $picks['facility_guide_id'];
        $boatmanId = $picks['facility_boatman_id'];
        if ($guideId !== null && $guideId === $boatmanId) {
            throw ValidationException::withMessages(['facility_boatman_id' => __('Pick a different person as boatman.')]);
        }

        $guides = FacilityGuide::withTrashed()->where('property_id', $propertyId)
            ->whereKey(array_values(array_filter([$guideId, $boatmanId])))->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach (['facility_guide_id', 'facility_boatman_id'] as $field) {
            $id = $picks[$field];
            $guide = $id === null ? null : $guides->get($id);
            if ($id !== null && ($guide === null || ((! $guide->active || $guide->trashed()) && $id !== $crew?->{$field}))) {
                throw ValidationException::withMessages([$field => __('That crew member is unavailable. Pick another.')]);
            }
        }

        $boatId = $picks['facility_boat_id'];
        if ($boatId !== null) {
            $boat = FacilityBoat::withTrashed()->where('property_id', $propertyId)->lockForUpdate()->find($boatId);
            if ($boat === null || ((! $boat->active || $boat->trashed()) && $boatId !== $crew?->facility_boat_id)) {
                throw ValidationException::withMessages(['facility_boat_id' => __('That boat is unavailable. Pick another.')]);
            }
        }
    }
}
