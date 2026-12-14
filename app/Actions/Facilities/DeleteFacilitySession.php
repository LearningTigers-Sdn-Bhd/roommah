<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Models\Facilities\Facility;
use App\Models\Facilities\FacilitySession;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteFacilitySession
{
    public function __invoke(User $actor, Facility $facility, FacilitySession $session): void
    {
        DB::transaction(function () use ($actor, $facility, $session): void {
            Facility::query()->where('property_id', $facility->property_id)->lockForUpdate()->findOrFail($facility->id);
            $session = $facility->sessions()->where('property_id', $facility->property_id)->findOrFail($session->id);
            $session->delete();

            activity()->causedBy($actor)->event('facility_session.deleted')
                ->withProperties([
                    'property_id' => $session->property_id,
                    'facility_id' => $session->facility_id,
                    'starts_at' => $session->starts_at,
                    'ends_at' => $session->ends_at,
                ])
                ->tap(static function (Activity $activity) use ($session): void {
                    $activity->property_id = $session->property_id;
                })->log('Facility session deleted');
        });
    }
}
