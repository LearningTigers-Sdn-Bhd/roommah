<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Enums\Owners\CostScope;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreatePropertyCost
{
    public function __construct(
        private readonly LogOwnerEvent $log,
        private readonly CheckCostRooms $checkRooms,
    ) {}

    /**
     * @param  array<string, mixed>  $details  Validated cost fields, with dates already on month boundaries.
     * @param  list<int>  $roomIds  The chosen rooms. Ignored unless the scope is chosen units.
     */
    public function __invoke(Property $property, User $actor, array $details, array $roomIds): PropertyCost
    {
        return DB::transaction(function () use ($property, $actor, $details, $roomIds): PropertyCost {
            $scope = CostScope::from((string) $details['scope']);
            $roomIds = $scope === CostScope::ChosenUnits ? $this->checkRooms->forChosen($property, $roomIds) : [];

            $cost = new PropertyCost($details);
            $cost->property_id = $property->id;
            $cost->created_by = $actor->id;
            $cost->save();
            $cost->rooms()->syncWithPivotValues($roomIds, ['property_id' => $property->id]);

            ($this->log)($cost, $actor, $property->id, 'property-cost.created', 'Property cost added', [
                'amount' => $cost->amount,
                'recurrence' => $cost->recurrence->value,
                'scope' => $cost->scope->value,
                'room_count' => count($roomIds),
            ]);

            return $cost;
        });
    }
}
