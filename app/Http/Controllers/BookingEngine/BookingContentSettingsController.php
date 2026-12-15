<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\SetOnlineRate;
use App\Actions\BookingEngine\UpdateBookingContent;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\SetOnlineRateRequest;
use App\Http\Requests\BookingEngine\UpdateBookingContentRequest;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingContent;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BookingContentSettingsController extends Controller
{
    public function edit(Property $property, BookingContent $content): Response
    {
        return Inertia::render('settings/booking-website/content', $content->editableContent($property));
    }

    public function update(UpdateBookingContentRequest $request, Property $property, UpdateBookingContent $update): RedirectResponse
    {
        $update($property, $request->validated());

        Toast::success(__('Website content saved.'));

        return back(303);
    }

    public function rate(SetOnlineRateRequest $request, Property $property, string $ratePlan, SetOnlineRate $update): RedirectResponse
    {
        abort_unless(filter_var($ratePlan, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false, 404);
        $update($property, (int) $ratePlan, (bool) $request->validated('bookable'));

        Toast::success(__('Online rate plan saved.'));

        return back(303);
    }
}
