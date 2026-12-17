<?php

declare(strict_types=1);

namespace App\Http\Controllers\BookingEngine;

use App\Actions\BookingEngine\SetBookingEngineMode;
use App\Enums\BookingEngine\BookingEngineMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\BookingEngine\SetBookingEngineModeRequest;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;

final class AdminBookingSiteController extends Controller
{
    public function mode(SetBookingEngineModeRequest $request, Property $property, SetBookingEngineMode $update): RedirectResponse
    {
        $update($property, $request->enum('mode', BookingEngineMode::class), $request->has('enabled') ? (bool) $request->validated('enabled') : null);

        return to_route('admin.properties.features', $property, 303);
    }
}
