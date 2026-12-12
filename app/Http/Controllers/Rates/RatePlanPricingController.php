<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\ExtendRates;
use App\Actions\Rates\SaveRates;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanDerivationData;
use App\Data\Rates\RatePlanSwitchData;
use App\Data\Rates\RatePricingRoomTypeData;
use App\Enums\Property\WeekendNights;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\SaveRatesRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\DerivedRatePlans;
use App\Services\Rates\RatesEndingCheck;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RatePlanPricingController extends Controller
{
    public function edit(
        Property $property,
        RatePlan $ratePlan,
        RatesEndingCheck $endingCheck,
        DerivedRatePlans $derivedRatePlans,
        PropertyToday $propertyToday,
    ): Response {
        $ratePlan->load(['roomTypes', 'parent', 'arrivalWeekdays']);
        $today = $propertyToday->date($property);
        $pricedUntil = $endingCheck->pricedUntil($ratePlan);

        $roomTypes = $ratePlan->roomTypes
            ->whereNull('archived_at')
            ->sortBy(['position', 'id'])
            ->map(static fn (RoomType $roomType): RatePricingRoomTypeData => RatePricingRoomTypeData::fromModel(
                $roomType,
                $pricedUntil[$roomType->id] ?? null,
                $endingCheck->isEnding($pricedUntil[$roomType->id] ?? null, $today),
            ))
            ->values()
            ->all();

        $settings = $property->settings()->first();

        return Inertia::render('settings/rate-plans/pricing', [
            'ratePlan' => RatePlanData::fromModel($ratePlan),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property),
            'roomTypes' => $roomTypes,
            'derivation' => RatePlanDerivationData::forPlan(
                $ratePlan,
                $derivedRatePlans->eligibleParents($ratePlan),
                $derivedRatePlans->cannotFollowReason($ratePlan),
            ),
            'weekendNights' => $settings?->weekend_nights->value ?? WeekendNights::FriSat->value,
            'currency' => $settings->currency ?? 'MYR',
        ]);
    }

    public function update(
        SaveRatesRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SaveRates $saveRates,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $written = $saveRates(
            $actor,
            $ratePlan,
            (string) $request->validated('from'),
            (string) $request->validated('to'),
            $request->roomTypes(),
            $request->toRestrictionsData(),
        );

        Toast::success(__('Prices saved for :count dates.', ['count' => $written]));

        return to_route('settings.rate-plans.pricing.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]);
    }

    public function extend(
        Request $request,
        Property $property,
        RatePlan $ratePlan,
        ExtendRates $extendRates,
        PropertyToday $propertyToday,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $written = $extendRates($actor, $ratePlan, $propertyToday->date($property));

        if ($written === 0) {
            Toast::error(__('There are no prices to copy yet. Set prices first.'));
        } else {
            Toast::success(__('Rates extended for :count dates.', ['count' => $written]));
        }

        return back(fallback: route('settings.rate-plans.pricing.edit', ['property' => $property->code, 'ratePlan' => $ratePlan->id]));
    }
}
