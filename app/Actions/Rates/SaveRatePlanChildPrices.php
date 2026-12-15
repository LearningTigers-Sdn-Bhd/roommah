<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PackageUnit;
use App\Events\Rates\RatesChanged;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class SaveRatePlanChildPrices
{
    /**
     * Save one child price per property age group and clear `needs_child_price_review`.
     *
     * @param  list<array{property_age_group_id: int, pricing: string, value: string|null}>  $prices
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $prices): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $prices): bool {
            $property = Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before editing child prices.', ['name' => $locked->name]),
                    'rate_plan_archived',
                );
            }

            if (! ($locked->pricing_basis->usesChildPrices() || $locked->package_unit === PackageUnit::PerGuest)) {
                throw ActionRefused::because(
                    __('Only per-guest rate plans use child age-group prices.'),
                    'child_prices_not_supported',
                );
            }

            $groupIds = $property->ageGroups()->pluck('id')->all();
            $wantedIds = array_column($prices, 'property_age_group_id');

            if (count($wantedIds) !== count($groupIds) || array_diff($wantedIds, $groupIds) !== []) {
                throw ActionRefused::because(
                    __('The age groups changed. Reload the page and try again.'),
                    'age_groups_mismatch',
                );
            }

            $existing = $locked->childPrices()->get()->keyBy('property_age_group_id');
            $changed = false;

            foreach ($prices as $price) {
                $pricing = AgeBandPricing::from($price['pricing']);
                $value = $pricing === AgeBandPricing::Free
                    ? null
                    : BigDecimal::of((string) $price['value'])->toScale(2, RoundingMode::HalfUp)->__toString();
                $row = $existing->get($price['property_age_group_id']);

                if ($row === null) {
                    $locked->childPrices()->create([
                        'property_age_group_id' => $price['property_age_group_id'],
                        'pricing' => $pricing,
                        'value' => $value,
                    ]);
                    $changed = true;
                } elseif ($row->pricing !== $pricing || $row->value !== $value) {
                    $row->update(['pricing' => $pricing, 'value' => $value]);
                    $changed = true;
                }
            }

            if ($locked->needs_child_price_review) {
                $locked->forceFill(['needs_child_price_review' => false])->save();
            }

            if ($changed) {
                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('rate_plan.child_prices_updated')
                    ->withProperties(['property_id' => $locked->property_id])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Rate plan child prices updated');

                RatesChanged::dispatch(
                    $locked->property_id,
                    now()->toDateString(),
                    now()->addDays(RatesChanged::PLAN_WINDOW_DAYS)->toDateString(),
                    null,
                    $locked->id,
                );
            }

            return $changed;
        });
    }
}
