<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Transportation\TransportCrewMember;
use App\Models\Transportation\TransportRun;
use App\Models\User;
use App\Services\BusinessDates\PropertyBusinessDate;
use Illuminate\Support\Facades\DB;

final class DeleteTransportCrewMember
{
    public function __construct(private readonly PropertyBusinessDate $businessDate) {}

    /** Past trips keep the crew member's name. */
    public function __invoke(User $actor, TransportCrewMember $member): void
    {
        DB::transaction(function () use ($actor, $member): void {
            $locked = TransportCrewMember::query()->where('property_id', $member->property_id)->lockForUpdate()->findOrFail($member->id);
            $floor = $this->businessDate->date($locked->property)->toDateString();
            if (TransportRun::query()->where('property_id', $locked->property_id)->where('date', '>=', $floor)
                ->whereNull('cancelled_at')->whereHas('crew', fn ($query) => $query->where('transport_crew.id', $locked->id))->exists()) {
                throw ActionRefused::because(__('Remove this crew member from upcoming trips before archiving.'), 'crew_in_use');
            }
            DB::table('transport_departure_crew')->where('property_id', $locked->property_id)->where('transport_crew_id', $locked->id)->delete();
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
