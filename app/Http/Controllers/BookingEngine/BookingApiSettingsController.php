<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\RotateBookingToken;
use App\Actions\BookingEngine\UpdateBookingSiteAccess;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\UpdateBookingSiteAccessRequest;
use App\Models\Property\Property;
use App\Services\BookingEngine\BookingContent;
use App\Support\Toast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class BookingApiSettingsController extends Controller
{
    public function edit(Property $property, BookingContent $content): Response
    {
        return Inertia::render('settings/booking-website/api', $content->access($property));
    }

    public function issue(Property $property, RotateBookingToken $rotate): JsonResponse
    {
        return response()->json(['token' => $rotate($property, true)], 201, ['Cache-Control' => 'no-store']);
    }

    public function revoke(Property $property, RotateBookingToken $rotate): RedirectResponse
    {
        $rotate($property, false);

        Toast::success(__('API token revoked.'));

        return back(303);
    }

    public function addresses(UpdateBookingSiteAccessRequest $request, Property $property, UpdateBookingSiteAccess $update): RedirectResponse
    {
        $update($property, $request->validated('urls'));

        Toast::success(__('Return addresses saved.'));

        return back(303);
    }
}
