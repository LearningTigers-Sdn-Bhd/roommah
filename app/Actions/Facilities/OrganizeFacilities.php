<?php

declare(strict_types=1);

namespace App\Actions\Facilities;

use App\Enums\Facilities\FacilityKind;
use App\Exceptions\ActionRefused;
use App\Models\Facilities\Facility;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class OrganizeFacilities
{
    /** @param list<int> $ids */
    public function reorder(User $actor, Property $property, FacilityKind $kind, array $ids): void
    {
        DB::transaction(function () use ($actor, $property, $kind, $ids): void {
            Property::query()->whereKey($property->id)->lockForUpdate()->firstOrFail(['id']);
            $active = Facility::query()->where('property_id', $property->id)->where('kind', $kind)->where('active', true)->ordered()->get(['id', 'position']);
            $oldIds = $active->modelKeys();
            if (count($oldIds) !== count($ids) || array_diff($ids, $oldIds) !== []) {
                throw ActionRefused::because(__('The facility list changed. Reload it before reordering.'), 'facility_order_changed');
            }
            if ($oldIds === $ids) {
                return;
            }
            foreach ($active->values() as $index => $slot) {
                Facility::query()->where('property_id', $property->id)->whereKey($ids[$index])->update(['position' => $slot->position]);
            }
            activity()->performedOn($property)->causedBy($actor)->event('facility.reordered')
                ->withProperties(['kind' => $kind->value, 'order' => $ids])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })->log('Facility order saved');
        });
    }

    public function move(User $actor, Facility $facility, FacilityKind $kind): void
    {
        DB::transaction(function () use ($actor, $facility, $kind): void {
            Property::query()->whereKey($facility->property_id)->lockForUpdate()->firstOrFail(['id']);
            $query = Facility::query()->where('property_id', $facility->property_id);
            $facility = (clone $query)->where('kind', $facility->kind)->lockForUpdate()->findOrFail($facility->id);
            if ($kind === $facility->kind) {
                throw ActionRefused::because(__('Choose a different kind.'), 'facility_kind_unchanged');
            }
            $from = $facility->kind;
            $facility->forceFill(['kind' => $kind, 'position' => ((int) $query->max('position')) + 1])->save();
            activity()->performedOn($facility)->causedBy($actor)->event('facility.kind_changed')
                ->withProperties(['from' => $from->value, 'to' => $kind->value])
                ->tap(static function (Activity $activity) use ($facility): void {
                    $activity->property_id = $facility->property_id;
                })->log('Facility kind changed');
        });
    }
}
