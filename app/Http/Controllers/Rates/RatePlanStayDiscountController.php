<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\CopyParentStayDiscounts;
use App\Actions\Rates\SaveRatePlanStayDiscounts;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanStayDiscountData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\Rates\PricingBasis;
use App\Enums\Rates\StayDiscountType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\SaveRatePlanStayDiscountsRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanStayDiscount;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RatePlanStayDiscountController extends Controller
{
    public function edit(Property $property, RatePlan $ratePlan): Response
    {
        abort_if($ratePlan->pricing_basis === PricingBasis::DayUse, 404);

        $ratePlan->load(['roomTypes', 'parent', 'arrivalWeekdays']);
        $discounts = $ratePlan->stayDiscounts()
            ->orderBy('min_nights')
            ->get()
            ->map(static fn (RatePlanStayDiscount $d): RatePlanStayDiscountData => RatePlanStayDiscountData::fromModel($d))
            ->values()
            ->all();

        $parentDiscounts = null;

        if ($discounts === [] && $ratePlan->parent !== null && $ratePlan->parent->stayDiscounts()->exists()) {
            $parentDiscounts = [
                'parentName' => $ratePlan->parent->name,
                'count' => $ratePlan->parent->stayDiscounts()->count(),
            ];
        }

        return Inertia::render('settings/rate-plans/discounts', [
            'ratePlan' => RatePlanData::fromModel($ratePlan),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property),
            'discounts' => $discounts,
            'parentDiscounts' => $parentDiscounts,
            'discountTypes' => StayDiscountType::options(),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function update(
        SaveRatePlanStayDiscountsRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SaveRatePlanStayDiscounts $saveDiscounts,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $saveDiscounts($actor, $ratePlan, $request->discounts());
        Toast::success(__('Long-stay discounts saved.'));

        return to_route('settings.rate-plans.discounts.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }

    public function copy(
        Request $request,
        Property $property,
        RatePlan $ratePlan,
        CopyParentStayDiscounts $copyParentDiscounts,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $copyParentDiscounts($actor, $ratePlan);
        Toast::success(__('Parent discounts copied.'));

        return to_route('settings.rate-plans.discounts.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }
}
