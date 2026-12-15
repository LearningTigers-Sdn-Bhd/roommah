<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\RateDerivation;
use App\Events\Rates\RatePlanStructureChanged;
use App\Events\Rates\RatesChanged;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\Rate;
use App\Models\Rates\RateOccupancyPrice;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Rates\DerivedRatePlans;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class SaveRatePlanDerivation
{
    public function __construct(
        private DerivedRatePlans $derivedRatePlans,
    ) {}

    /**
     * Link an active plan to an eligible parent (one level deep), or stop following when `$parentId` is null.
     * Serializes all derivation edits per property with Property::lockForUpdate() to prevent reciprocal cycles.
     */
    public function __invoke(
        User $actor,
        RatePlan $ratePlan,
        ?int $parentId,
        ?RateDerivation $derivation = null,
        ?string $value = null,
    ): bool {
        return DB::transaction(function () use ($actor, $ratePlan, $parentId, $derivation, $value): bool {
            Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before changing derivation.', ['name' => $locked->name]),
                    'rate_plan_archived',
                );
            }

            if ($parentId === null) {
                return $this->stopFollowing($actor, $locked);
            }

            if ($locked->pricing_basis === PricingBasis::DayUse) {
                throw ActionRefused::because(__('Day use plans cannot follow another plan.'), 'day_use_cannot_derive');
            }

            if ($locked->pricing_basis === PricingBasis::Package && $derivation !== RateDerivation::Percent) {
                throw ActionRefused::because(__('Choose a percentage for a derived package.'), 'package_requires_percent');
            }

            if ($derivation === null || $value === null) {
                throw ActionRefused::because(__('Enter a derivation type and value.'), 'derivation_incomplete');
            }

            $decimal = BigDecimal::of($value);

            if ($derivation === RateDerivation::Percent && $decimal->isLessThanOrEqualTo(-100)) {
                throw ActionRefused::because(__('A percentage reduction must be less than 100%.'), 'derivation_percent_out_of_range');
            }

            $parent = $this->derivedRatePlans->eligibleParents($locked)->firstWhere('id', $parentId);

            if ($parent === null) {
                throw ActionRefused::because(
                    __('The chosen parent plan is not eligible. Pick an active, non-derived plan of the same pricing basis that covers all room types.'),
                    'parent_ineligible',
                );
            }

            $formatted = $decimal->toScale(2, RoundingMode::HalfUp)->__toString();
            $locked->fill([
                'parent_rate_plan_id' => $parent->id,
                'derivation' => $derivation,
                'derivation_value' => $formatted,
            ]);

            if ($locked->getDirty() === []) {
                return false;
            }

            $locked->save();
            $cleared = $this->clearOwnPrices($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.derivation_saved')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'parent_rate_plan_id' => $parent->id,
                    'derivation' => $derivation->value,
                    'derivation_value' => $formatted,
                    'own_prices_cleared' => $cleared,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Rate plan follows another plan');

            RatesChanged::dispatch(
                $locked->property_id,
                now()->toDateString(),
                now()->addDays(RatesChanged::PLAN_WINDOW_DAYS)->toDateString(),
                null,
                $locked->id,
            );

            RatePlanStructureChanged::dispatch($locked->property_id);

            return true;
        });
    }

    private function stopFollowing(User $actor, RatePlan $ratePlan): bool
    {
        if ($ratePlan->parent_rate_plan_id === null) {
            return false;
        }

        $parentId = $ratePlan->parent_rate_plan_id;
        $ratePlan->forceFill([
            'parent_rate_plan_id' => null,
            'derivation' => null,
            'derivation_value' => null,
        ])->save();

        activity()
            ->performedOn($ratePlan)
            ->causedBy($actor)
            ->event('rate_plan.derivation_removed')
            ->withProperties([
                'property_id' => $ratePlan->property_id,
                'parent_rate_plan_id' => $parentId,
            ])
            ->tap(static function (Activity $activity) use ($ratePlan): void {
                $activity->property_id = $ratePlan->property_id;
            })
            ->log('Rate plan stopped following another plan');

        RatesChanged::dispatch(
            $ratePlan->property_id,
            now()->toDateString(),
            now()->addDays(RatesChanged::PLAN_WINDOW_DAYS)->toDateString(),
            null,
            $ratePlan->id,
        );

        RatePlanStructureChanged::dispatch($ratePlan->property_id);

        return true;
    }

    /**
     * Clear own amounts and occupancy prices while preserving restriction columns.
     */
    private function clearOwnPrices(RatePlan $ratePlan): int
    {
        $allRateIds = Rate::query()
            ->where('property_id', $ratePlan->property_id)
            ->where('rate_plan_id', $ratePlan->id)
            ->pluck('id');

        if ($allRateIds->isEmpty()) {
            return 0;
        }

        RateOccupancyPrice::query()->whereIn('rate_id', $allRateIds)->delete();

        return Rate::query()
            ->where('property_id', $ratePlan->property_id)
            ->where('rate_plan_id', $ratePlan->id)
            ->whereNotNull('amount')
            ->update(['amount' => null]);
    }
}
