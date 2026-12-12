<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Exceptions\ActionRefused;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanStayDiscount;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CopyParentStayDiscounts
{
    public function __construct(
        private SaveRatePlanStayDiscounts $saveRatePlanStayDiscounts,
    ) {}

    /**
     * Copy the parent plan's long-stay discounts onto a derived plan that currently has none.
     */
    public function __invoke(User $actor, RatePlan $ratePlan): void
    {
        DB::transaction(function () use ($actor, $ratePlan): void {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null || $locked->parent_rate_plan_id === null || $locked->stayDiscounts()->exists()) {
                throw ActionRefused::because(
                    __('Discounts can only be copied onto an active derived plan that has no discounts yet.'),
                    'cannot_copy_parent_discounts',
                );
            }

            $parent = RatePlan::query()->find($locked->parent_rate_plan_id);

            if ($parent === null) {
                throw ActionRefused::because(__('Parent rate plan not found.'), 'parent_not_found');
            }

            $rules = array_values($parent->stayDiscounts()->orderBy('min_nights')->get()
                ->map(static fn (RatePlanStayDiscount $discount): array => [
                    'min_nights' => $discount->min_nights,
                    'discount_type' => $discount->discount_type->value,
                    'value' => $discount->value,
                    'per_room' => $discount->per_room,
                    'from_night' => $discount->from_night,
                ])
                ->all());

            if ($rules === []) {
                throw ActionRefused::because(__('The parent rate plan has no stay discounts to copy.'), 'parent_has_no_discounts');
            }

            ($this->saveRatePlanStayDiscounts)($actor, $locked, $rules);
        });
    }
}
