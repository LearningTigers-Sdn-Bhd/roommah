<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SaveBulkRates;
use App\Actions\Rates\SaveRates;
use App\Data\Rates\RateBulkPlanData;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePricingRoomTypeData;
use App\Enums\Property\WeekendNights;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\RateBulkRequest;
use App\Http\Requests\Rates\RateCalendarRequest;
use App\Http\Requests\Rates\SaveBulkRatesRequest;
use App\Http\Requests\Rates\SaveRatesRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\RateBulkSavedPrices;
use App\Services\Rates\RatesEndingCheck;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

final class RateBulkController extends Controller
{
    public function edit(
        RateBulkRequest $request,
        Property $property,
        PropertyToday $propertyToday,
        RatesEndingCheck $ratesEndingCheck,
        RateBulkSavedPrices $savedPrices,
    ): Response {
        $plans = $property->ratePlans()->active()->ordered()->with(['parent', 'roomTypes', 'arrivalWeekdays'])->get();
        $selected = $plans->firstWhere('id', $request->integer('plan')) ?? $plans->first();
        $today = $propertyToday->date($property);
        $pricedUntil = $selected === null ? [] : $ratesEndingCheck->pricedUntil($selected);
        $settings = $property->settings()->first();

        $from = is_string($request->validated('from')) ? $request->validated('from') : null;
        $to = is_string($request->validated('to')) ? $request->validated('to') : null;

        return Inertia::render('rates/bulk', [
            'plans' => array_values($plans->map(static fn (RatePlan $plan): RateBulkPlanData => RateBulkPlanData::fromModel($plan))->all()),
            'ratePlan' => $selected === null ? null : RatePlanData::fromModel($selected),
            'roomTypes' => $selected === null ? [] : array_values($selected->roomTypes
                ->whereNull('archived_at')
                ->sortBy(['position', 'id'])
                ->map(static fn (RoomType $roomType): RatePricingRoomTypeData => RatePricingRoomTypeData::fromModel(
                    $roomType,
                    $pricedUntil[$roomType->id] ?? null,
                    $ratesEndingCheck->isEnding($pricedUntil[$roomType->id] ?? null, $today),
                ))
                ->all()),
            'currency' => $settings->currency ?? 'MYR',
            'weekendNights' => $settings?->weekend_nights->value ?? WeekendNights::FriSat->value,
            'today' => $today->toDateString(),
            'from' => $from ?? '',
            'to' => $to ?? '',
            'saved' => $savedPrices->forRange($property, $from, $to, $today->toDateString()),
        ]);
    }

    public function updateOne(
        SaveRatesRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SaveRates $saveRates,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $from = (string) $request->validated('from');
        $to = (string) $request->validated('to');

        $written = $saveRates($actor, $ratePlan, $from, $to, $request->roomTypes(), $request->toRestrictionsData());
        Toast::success(trans_choice('Rates saved for :count date.|Rates saved for :count dates.', $written));

        $lastShown = Date::parse($from)->addDays(RateCalendarRequest::MAX_DAYS - 1)->min(Date::parse($to));

        return to_route('rates.calendar', ['property' => $property->code, 'from' => $from, 'to' => $lastShown->toDateString()]);
    }

    public function saveMany(
        SaveBulkRatesRequest $request,
        Property $property,
        SaveBulkRates $saveBulkRates,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $from = (string) $request->validated('from');
        $to = (string) $request->validated('to');

        $written = $saveBulkRates($actor, $property, $from, $to, $request->plans(), $request->toRestrictionsData());
        Toast::success(trans_choice('Rates saved for :count date.|Rates saved for :count dates.', $written));

        $lastShown = Date::parse($from)->addDays(RateCalendarRequest::MAX_DAYS - 1)->min(Date::parse($to));

        return to_route('rates.calendar', ['property' => $property->code, 'from' => $from, 'to' => $lastShown->toDateString()]);
    }
}
