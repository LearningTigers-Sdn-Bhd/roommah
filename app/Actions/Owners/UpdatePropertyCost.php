<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\CostScope;
use App\Exceptions\ActionRefused;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class UpdatePropertyCost
{
    public function __construct(
        private readonly LogOwnerEvent $log,
        private readonly CheckCostRooms $checkRooms,
    ) {}

    /**
     * Saves a cost. Issued statements keep their snapshots, so a changed past month only makes them out of date.
     * Returns false and logs nothing when nothing changed.
     *
     * @param  array<string, mixed>  $details
     * @param  list<int>  $roomIds
     */
    public function __invoke(Property $property, User $actor, PropertyCost $propertyCost, array $details, array $roomIds): bool
    {
        return DB::transaction(function () use ($property, $actor, $propertyCost, $details, $roomIds): bool {
            $cost = PropertyCost::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($propertyCost->id);

            if ($cost->archived_at !== null) {
                throw ActionRefused::because(__('This cost has been archived and cannot be edited.'), 'cost_archived');
            }

            $scope = CostScope::from((string) $details['scope']);
            $roomIds = $scope === CostScope::ChosenUnits ? $this->checkRooms->forChosen($property, $roomIds) : [];
            $current = $cost->rooms()->pluck('rooms.id')->map(intval(...))->sort()->values()->all();

            $cost->fill($details);
            $fields = array_keys($cost->getDirty());
            $roomsChanged = $current !== $roomIds;

            if ($fields === [] && ! $roomsChanged) {
                return false;
            }

            $cost->save();
            $cost->rooms()->syncWithPivotValues($roomIds, ['property_id' => $property->id]);

            ($this->log)($cost, $actor, $property->id, 'property-cost.updated', 'Property cost updated', [
                'fields' => $roomsChanged ? [...$fields, 'rooms'] : $fields,
            ]);

            return true;
        });
    }
}
