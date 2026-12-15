<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\SetBookingPaymentMode;
use App\Actions\BookingEngine\SetBookingSitePublication;
use App\Actions\BookingEngine\UpdateBookingSite;
use App\Enums\Payments\PaymentMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\SetBookingSitePublicationRequest;
use App\Http\Requests\BookingEngine\UpdateBookingPaymentModeRequest;
use App\Http\Requests\BookingEngine\UpdateBookingSiteRequest;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingContent;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BookingSiteSettingsController extends Controller
{
    public function edit(Property $property, BookingContent $content): Response
    {
        return Inertia::render('settings/booking-website/general', $content->settings($property));
    }

    public function update(UpdateBookingSiteRequest $request, Property $property, UpdateBookingSite $update): RedirectResponse
    {
        $update($property, $request->validated());

        Toast::success(__('Booking website saved.'));

        return back(303);
    }

    public function publication(SetBookingSitePublicationRequest $request, Property $property, SetBookingSitePublication $publish): RedirectResponse
    {
        $publish($property, (bool) $request->validated('published'));

        Toast::success($request->boolean('published') ? __('Booking website published.') : __('Booking website unpublished.'));

        return back(303);
    }

    public function paymentMode(UpdateBookingPaymentModeRequest $request, Property $property, SetBookingPaymentMode $set): RedirectResponse
    {
        $set($property, PaymentMode::from($request->validated('payment_mode')));

        Toast::success(__('Payment mode saved.'));

        return back(303);
    }
}
