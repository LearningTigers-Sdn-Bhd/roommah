<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\StayDiscountType;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Facades\DB;

final class SaveRatePlanStayDiscounts
{
    /**
     * Replace the plan's long-stay discount rules, matched by `min_nights`.
     * `per_room` is stored true only for Amount rules on PerGuest plans.
     *
     * @param  list<array{min_nights: int, discount_type: string, value: string, per_room?: bool, from_night: int}>  $discounts
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $discounts): bool
    {
        return DB::transaction(function () use ($actor, $ratePlan, $discounts): bool {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is archived. Restore it before editing discounts.', ['name' => $locked->name]),
                    'rate_plan_archived',
                );
            }

            if ($locked->pricing_basis === PricingBasis::DayUse) {
                throw ActionRefused::because(
                    __('Day use plans do not support long-stay discounts.'),
                    'day_use_discounts_not_supported',
                );
            }

            $existing = $locked->stayDiscounts()->get()->keyBy('min_nights');
            $changed = false;

            foreach ($discounts as $discount) {
                $type = StayDiscountType::from($discount['discount_type']);
                $value = BigDecimal::of($discount['value'])->toScale(2, RoundingMode::HalfUp)->__toString();
                $perRoom = $type === StayDiscountType::Amount
                    && $locked->pricing_basis === PricingBasis::PerGuest
                    && (bool) ($discount['per_room'] ?? false);

                $attributes = [
                    'discount_type' => $type,
                    'value' => $value,
                    'per_room' => $perRoom,
                    'from_night' => (int) $discount['from_night'],
                ];

                $row = $existing->get($discount['min_nights']);

                if ($row === null) {
                    $locked->stayDiscounts()->create(['min_nights' => (int) $discount['min_nights'], ...$attributes]);
                    $changed = true;
                } elseif (
                    $row->discount_type !== $attributes['discount_type']
                    || $row->value !== $attributes['value']
                    || $row->per_room !== $attributes['per_room']
                    || $row->from_night !== $attributes['from_night']
                ) {
                    $row->update($attributes);
                    $changed = true;
                }
            }

            $removed = $existing->keys()->diff(array_column($discounts, 'min_nights'));

            if ($removed->isNotEmpty()) {
                $locked->stayDiscounts()->whereIn('min_nights', $removed->all())->delete();
                $changed = true;
            }

            if ($changed) {
                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('rate_plan.stay_discounts_updated')
                    ->withProperties(['property_id' => $locked->property_id])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Rate plan long-stay discounts updated');
            }

            return $changed;
        });
    }
}
