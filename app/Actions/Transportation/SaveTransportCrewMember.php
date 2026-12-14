<?php

declare(strict_types=1);

namespace App\Actions\Transportation;

use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Transportation\TransportCrewMember;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class SaveTransportCrewMember
{
    /**
     * @param  array{name: string, phone: string|null, works_for: string|null, active: bool}  $attributes  The phone is in E.164.
     */
    public function __invoke(Property $property, User $actor, array $attributes, ?TransportCrewMember $member = null): TransportCrewMember
    {
        return DB::transaction(function () use ($property, $actor, $attributes, $member): TransportCrewMember {
            $isNew = $member === null;
            $member = $isNew
                ? new TransportCrewMember
                : TransportCrewMember::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($member->id);

            if ($isNew) {
                $member->property_id = $property->id;
            }

            $member->fill($attributes)->save();

            activity()
                ->performedOn($member)
                ->causedBy($actor)
                ->event($isNew ? 'transport_crew.created' : 'transport_crew.updated')
                ->withProperties(['property_id' => $property->id, 'name' => $member->name])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log($isNew ? 'Transport crew member added' : 'Transport crew member updated');

            return $member;
        });
    }
}
