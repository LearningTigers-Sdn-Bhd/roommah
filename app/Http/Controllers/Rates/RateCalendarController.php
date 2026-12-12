<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\ExtendRates;
use App\Actions\Rates\SaveRateCalendarChanges;
use App\Data\Rates\RatePlanData;
use App\Data\Rates\RatePlanSwitchData;
use App\Enums\Property\WeekendNights;
use App\Enums\Staff\PermissionEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\RateCalendarRequest;
use App\Http\Requests\Rates\SaveRateCalendarChangesRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Rates\RateCalendarService;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RateCalendarController extends Controller
{
    public function index(
        RateCalendarRequest $request,
        Property $property,
        PropertyToday $propertyToday,
        RateCalendarService $rateCalendarService,
    ): Response {
        $today = $propertyToday->date($property);
        [$from, $to] = $request->range($today);
        $settings = $property->settings()->first();
        $currency = $settings->currency ?? 'MYR';
        $weekendNights = $settings->weekend_nights ?? WeekendNights::FriSat;

        return Inertia::render('rates/calendar', [
            'calendar' => $rateCalendarService->forRange($property, $from, $to, $today, $currency),
            'currency' => $currency,
            'today' => $today->toDateString(),
            'weekendDays' => $weekendNights->isoWeekdays(),
            'canManage' => $request->user()?->can(PermissionEnum::RatesManage->value) ?? false,
        ]);
    }

    public function updateMany(
        SaveRateCalendarChangesRequest $request,
        Property $property,
        SaveRateCalendarChanges $saveChanges,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $saved = $saveChanges($actor, $property, $request->changes());
        Toast::success(trans_choice('Saved :count change.|Saved :count changes.', $saved));

        return back(fallback: route('rates.calendar', ['property' => $property->code]));
    }

    public function extend(
        Request $request,
        Property $property,
        RatePlan $ratePlan,
        PropertyToday $propertyToday,
        ExtendRates $extendRates,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();

        $written = $extendRates($actor, $ratePlan, $propertyToday->date($property));

        if ($written === 0) {
            Toast::error(__('There are no prices to copy yet. Set prices first.'));
        } else {
            Toast::success(trans_choice('Prices extended by :count date.|Prices extended by :count dates.', $written));
        }

        return back(fallback: route('rates.calendar', ['property' => $property->code]));
    }

    public function savedPrices(
        RateCalendarRequest $request,
        Property $property,
        RatePlan $ratePlan,
        PropertyToday $propertyToday,
        RateCalendarService $rateCalendarService,
    ): Response {
        $today = $propertyToday->date($property);
        [$from, $to] = $request->range($today);
        $settings = $property->settings()->first();
        $currency = $settings->currency ?? 'MYR';
        $ratePlan->load(['roomTypes', 'parent', 'arrivalWeekdays']);

        return Inertia::render('settings/rate-plans/saved-prices', [
            'ratePlan' => RatePlanData::fromModel($ratePlan),
            'ratePlanSwitch' => RatePlanSwitchData::forProperty($property),
            'calendar' => $rateCalendarService->forPlan($property, $ratePlan, $from, $to, $currency),
            'currency' => $currency,
            'today' => $today->toDateString(),
        ]);
    }
}
