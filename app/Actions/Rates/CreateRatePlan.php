<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PackageUnit;
use App\Enums\Rates\PricingBasis;
use App\Events\Rates\RatePlanStructureChanged;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Rates\RatePlanCoverage;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateRatePlan
{
    public function __construct(
        private RatePlanCoverage $coverage,
    ) {}

    /**
     * Add a rate plan at the end of the list, linked to the given room types.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<int>  $roomTypeIds
     */
    public function __invoke(Property $property, User $actor, array $attributes, array $roomTypeIds = []): RatePlan
    {
        $basis = PricingBasis::from((string) $attributes['pricing_basis']);

        if ($basis === PricingBasis::PerBed && ! in_array(PricingBasis::PerBed, PricingBasis::availableFor($property), true)) {
            throw ActionRefused::because(
                __('Per bed rate plans are not available yet.'),
                'bed_room_types_disabled',
            );
        }

        try {
            return DB::transaction(function () use ($property, $actor, $attributes, $roomTypeIds, $basis): RatePlan {
                $lockedProperty = Property::query()->lockForUpdate()->findOrFail($property->id);
                $wantedRoomTypes = array_values(array_unique(array_map(intval(...), $roomTypeIds)));

                if (array_diff($wantedRoomTypes, $this->coverage->sellableRoomTypeIds($lockedProperty->id, $basis)) !== []) {
                    throw ActionRefused::because(
                        __('The room types changed. Reload the page and try again.'),
                        'room_types_ineligible',
                    );
                }

                $ratePlan = new RatePlan($attributes);
                $ratePlan->property_id = $lockedProperty->id;
                $ratePlan->position = ((int) $lockedProperty->ratePlans()->max('position')) + 1;
                $ratePlan->save();

                if ($wantedRoomTypes !== []) {
                    $ratePlan->roomTypes()->attach($wantedRoomTypes);
                }

                if (($ratePlan->pricing_basis->usesChildPrices() || $ratePlan->package_unit === PackageUnit::PerGuest)) {
                    foreach ($lockedProperty->ageGroups()->get() as $index => $ageGroup) {
                        $ratePlan->childPrices()->create($index === 0
                            ? ['property_age_group_id' => $ageGroup->id, 'pricing' => AgeBandPricing::Free, 'value' => null]
                            : ['property_age_group_id' => $ageGroup->id, 'pricing' => AgeBandPricing::Percent, 'value' => '50.00']);
                    }
                }

                activity()
                    ->performedOn($ratePlan)
                    ->causedBy($actor)
                    ->event('rate_plan.created')
                    ->withProperties([
                        'property_id' => $lockedProperty->id,
                        'name' => $ratePlan->name,
                        'pricing_basis' => $ratePlan->pricing_basis->value,
                        'room_type_ids' => $wantedRoomTypes,
                    ])
                    ->tap(static function (Activity $activity) use ($lockedProperty): void {
                        $activity->property_id = $lockedProperty->id;
                    })
                    ->log('Rate plan created');

                RatePlanStructureChanged::dispatch($lockedProperty->id);

                return $ratePlan;
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => __('Another active rate plan already uses this name.'),
            ]);
        }
    }
}
