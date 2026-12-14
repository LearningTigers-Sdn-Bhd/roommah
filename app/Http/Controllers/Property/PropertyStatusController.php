<?php

declare(strict_types=1);

namespace App\Http\Controllers\Property;

use App\Data\Property\CurrentPropertyData;
use App\Enums\Property\PropertyStatus;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsurePropertyAccess;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class PropertyStatusController extends Controller
{
    public function dashboard(Property $property): Response
    {
        return Inertia::render('property/dashboard', [
            'property' => CurrentPropertyData::fromProperty($property),
        ]);
    }

    public function suspended(Property $property): Response
    {
        return Inertia::render('property/suspended', [
            'property' => CurrentPropertyData::fromProperty($property),
        ]);
    }

    public function notLive(Request $request, Property $property): Response|RedirectResponse
    {
        if ($property->status === PropertyStatus::Live) {
            return to_route('property.dashboard', ['property' => $property->code]);
        }

        return Inertia::render('property/not-live', [
            'property' => CurrentPropertyData::fromProperty($property),
            'onboardingUrl' => $request->attributes->getBoolean(EnsurePropertyAccess::ONBOARDING_OWNER)
                ? route('property.onboarding.show', $property, absolute: false) : null,
        ]);
    }
}
