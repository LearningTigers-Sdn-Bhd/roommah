<?php

declare(strict_types=1);

namespace App\Http\Controllers\SelfCheckIn;

use App\Features\SelfCheckIn;
use App\Features\WalkInBooking;
use App\Http\Controllers\Controller;
use App\Http\Requests\SelfCheckIn\SetSelfCheckInEnabledRequest;
use App\Models\Property\Property;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Laravel\Pennant\Feature;

final class AdminSelfCheckInFeatureController extends Controller
{
    public function __invoke(SetSelfCheckInEnabledRequest $request, Property $property): Response|RedirectResponse
    {
        $enabled = $request->enabled();
        $feature = Feature::for($property);
        $flag = $request->routeIs('admin.properties.walk-in-booking.feature') ? WalkInBooking::class : SelfCheckIn::class;
        $enabled ? $feature->activate($flag) : $feature->deactivate($flag);

        if ($request->expectsJson()) {
            return response()->noContent();
        }

        Toast::success($enabled ? __('Self check-in enabled.') : __('Self check-in disabled.'));

        return to_route('admin.properties.features', $property);
    }
}
