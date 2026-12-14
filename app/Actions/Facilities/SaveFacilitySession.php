<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SaveFacilitySession
{
    /** @param array{starts_at: string, ends_at: string} $times */
    public function __invoke(User $actor, Facility $facility, FacilitySession $session, array $times): void
    {
        DB::transaction(function () use ($actor, $facility, $session, $times): void {
            Facility::query()->where('property_id', $facility->property_id)->lockForUpdate()->findOrFail($facility->id);
            $sessions = $facility->sessions()->where('property_id', $facility->property_id);
            $session = (clone $sessions)->findOrFail($session->id);

            if ($sessions->whereKeyNot($session->id)->where($times)->exists()) {
                throw ValidationException::withMessages(['ends_at' => __('This facility already has a session at these times.')]);
            }

            $session->fill($times)->save();

            activity()->performedOn($session)->causedBy($actor)->event('facility_session.updated')
                ->withProperties(['property_id' => $facility->property_id, 'facility_id' => $facility->id, ...$times])
                ->tap(static function (Activity $activity) use ($facility): void {
                    $activity->property_id = $facility->property_id;
                })->log('Facility session updated');
        });
    }
}
