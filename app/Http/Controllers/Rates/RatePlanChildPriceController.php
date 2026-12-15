<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SaveRatePlanChildPrices;
use App\Data\Rates\RatePlanChildPriceData;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\Catalogues\AgeBandPricing;
use App\Enums\Rates\PackageUnit;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\SaveRatePlanChildPricesRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rates\RatePlanChildPrice;
use App\Models\User;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class RatePlanChildPriceController extends Controller
{
    public function edit(Property $property, RatePlan $ratePlan): Response
    {
        abort_unless(($ratePlan->pricing_basis->usesChildPrices() || $ratePlan->package_unit === PackageUnit::PerGuest), 404);

        $ratePlan->load(['roomTypes', 'parent', 'arrivalWeekdays']);

        $childPrices = $ratePlan->childPrices()
            ->with('ageGroup')
            ->get()
            ->sortBy('ageGroup.min_age')
            ->map(static fn (RatePlanChildPrice $childPrice): RatePlanChildPriceData => RatePlanChildPriceData::fromModel($childPrice))
            ->values()
            ->all();

        return Inertia::render('settings/rate-plans/child-prices', [
            'ratePlan' => RatePlanData::fromModel($ratePlan),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property),
            'childPrices' => $childPrices,
            'ageBandPricings' => AgeBandPricing::options(),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function update(
        SaveRatePlanChildPricesRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SaveRatePlanChildPrices $saveChildPrices,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $saveChildPrices($actor, $ratePlan, $request->prices());
        Toast::success(__('Child prices saved.'));

        return to_route('settings.rate-plans.child-prices.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }
}
