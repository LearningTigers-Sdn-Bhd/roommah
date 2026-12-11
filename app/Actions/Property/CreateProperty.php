<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Enums\Property\PropertyStatus;
use App\Enums\Property\PropertyType;
use App\Events\Property\PropertyCreated;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateProperty
{
    public function __construct(
        private IssuePropertyCode $issuePropertyCode,
        private SeedPropertyDefaults $seedPropertyDefaults,
    ) {}

    /**
     * Create a new property in Onboarding status with defaults seeded.
     */
    public function __invoke(
        User $admin,
        string $name,
        PropertyType $type,
        string $countryCode = 'MY',
    ): Property {
        return DB::transaction(function () use ($admin, $name, $type, $countryCode): Property {
            $property = new Property;
            $property->forceFill([
                'code' => ($this->issuePropertyCode)(),
                'name' => trim($name),
                'type' => $type,
                'status' => PropertyStatus::Onboarding,
                'country_code' => strtoupper($countryCode),
                'onboarding_started_at' => now(),
            ]);
            $property->save();

            ($this->seedPropertyDefaults)($property);
            PropertyCreated::dispatch($property);

            activity()
                ->performedOn($property)
                ->causedBy($admin)
                ->event('property.created')
                ->withProperties([
                    'type' => $type->value,
                    'country_code' => $property->country_code,
                ])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Property created');

            return $property->refresh();
        });
    }
}
