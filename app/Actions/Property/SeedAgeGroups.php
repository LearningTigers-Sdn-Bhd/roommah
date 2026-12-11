<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Models\Property\Property;
use Illuminate\Support\Facades\DB;

final class SeedAgeGroups
{
    /**
     * Seed Infant (0-3) and Child (4-11) when the property has no age groups yet.
     */
    public function __invoke(Property $property): void
    {
        DB::transaction(function () use ($property): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->ageGroups()->exists()) {
                return;
            }

            $locked->ageGroups()->createMany([
                ['label' => 'Infant', 'min_age' => 0, 'max_age' => 3],
                ['label' => 'Child', 'min_age' => 4, 'max_age' => 11],
            ]);
        });
    }
}
