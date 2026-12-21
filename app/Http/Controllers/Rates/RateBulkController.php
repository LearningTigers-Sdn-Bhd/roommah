<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SaveBulkRates;
use App\Actions\Rates\SaveRates;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\PreviewBulkRatesRequest;
use App\Http\Requests\Rates\RateBulkRequest;
use App\Http\Requests\Rates\RateCalendarRequest;
use App\Http\Requests\Rates\SaveBulkRatesRequest;
use App\Http\Requests\Rates\SaveRatesRequest;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Rates\RateBulkSavedPrices;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Date;

final class RateBulkController extends Controller
{
    public function edit(RateBulkRequest $request, Property $property): RedirectResponse
    {
        return to_route('rates.calendar', ['property' => $property->code, 'bulk' => 1, 'plan' => $request->validated('plan'), 'bulk_from' => $request->validated('from'), 'bulk_to' => $request->validated('to')]);
    }

    public function preview(PreviewBulkRatesRequest $request, Property $property, RateBulkSavedPrices $prices): JsonResponse
    {
        return response()->json($prices->preview($property, $request->validated()));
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
