<?php

declare(strict_types=1);

namespace App\Actions\Owners;

use App\Exceptions\ActionRefused;
use App\Models\Owners\PropertyCost;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class ArchivePropertyCost
{
    public function __construct(private readonly LogOwnerEvent $log) {}

    /**
     * Takes a cost out of every new calculation. Issued statements keep their snapshots.
     */
    public function __invoke(Property $property, User $actor, PropertyCost $propertyCost): void
    {
        DB::transaction(function () use ($property, $actor, $propertyCost): void {
            $cost = PropertyCost::query()->where('property_id', $property->id)->lockForUpdate()->findOrFail($propertyCost->id);

            if ($cost->archived_at !== null) {
                throw ActionRefused::because(__('This cost has already been archived.'), 'cost_archived');
            }

            $cost->forceFill(['archived_at' => now()])->save();

            ($this->log)($cost, $actor, $property->id, 'property-cost.archived', 'Property cost archived');
        });
    }
}
