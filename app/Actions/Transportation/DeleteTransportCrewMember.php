<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Models\Platform\Activity;
use App\Models\Transportation\TransportCrewMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteTransportCrewMember
{
    /**
     * Turns the person off and soft deletes them. Past trips keep the name. Refusing while an upcoming trip has them
     * arrives with the boat and transfer boards, the first place a crew member is put on a trip.
     */
    public function __invoke(User $actor, TransportCrewMember $member): void
    {
        DB::transaction(function () use ($actor, $member): void {
            $locked = TransportCrewMember::query()->where('property_id', $member->property_id)->lockForUpdate()->findOrFail($member->id);
            $locked->forceFill(['active' => false])->save();
            $locked->delete();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('transport_crew.deleted')
                ->withProperties(['property_id' => $locked->property_id, 'name' => $locked->name])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Transport crew member deleted');
        });
    }
}
