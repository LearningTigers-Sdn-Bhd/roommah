<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Exceptions\ActionRefused;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateDerivedRatePlan
{
    public function __construct(
        private CreateRatePlan $createRatePlan,
        private SaveRatePlanDerivation $saveRatePlanDerivation,
    ) {}

    /**
     * Atomically create a new rate plan following `$parent` on the chosen subset of its active room types.
     *
     * @param  list<int>  $roomTypeIds
     */
    public function __invoke(
        User $actor,
        RatePlan $parent,
        string $name,
        RateDerivation $derivation,
        string $signedValue,
        array $roomTypeIds,
    ): RatePlan {
        return DB::transaction(function () use ($actor, $parent, $name, $derivation, $signedValue, $roomTypeIds): RatePlan {
            $property = Property::query()->lockForUpdate()->findOrFail($parent->property_id);
            $lockedParent = RatePlan::query()->with('roomTypes')->lockForUpdate()->findOrFail($parent->id);
            $parentRoomTypeIds = $lockedParent->roomTypes->whereNull('archived_at')->pluck('id')->all();
            $wanted = array_values(array_unique(array_map(intval(...), $roomTypeIds)));

            if (
                $lockedParent->archived_at !== null
                || $lockedParent->pricing_basis === PricingBasis::DayUse
                || $lockedParent->parent_rate_plan_id !== null
                || ($wanted === [] && $lockedParent->fixed_nights !== 0)
                || array_diff($wanted, $parentRoomTypeIds) !== []
            ) {
                throw ActionRefused::because(
                    __('The parent rate plan or its room types changed. Reload the page and try again.'),
                    'derived_plan_parent_ineligible',
                );
            }

            $ratePlan = ($this->createRatePlan)($property, $actor, [
                'name' => $name,
                'pricing_basis' => $lockedParent->pricing_basis->value, 'fixed_nights' => $lockedParent->fixed_nights, 'package_unit' => $lockedParent->package_unit,
            ], $wanted);

            ($this->saveRatePlanDerivation)($actor, $ratePlan, $lockedParent->id, $derivation, $signedValue);

            return $ratePlan->refresh();
        });
    }
}
