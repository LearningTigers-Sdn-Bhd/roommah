<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\DecideGoLive;
use App\Actions\Onboarding\SubmitGoLive;
use App\Enums\Onboarding\GoLiveDecision;
use App\Enums\Onboarding\Step;
use App\Enums\Property\PropertyStatus;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

final class OwnerGoLiveController
{
    public function submit(Request $request, Property $property, SubmitGoLive $submit): RedirectResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        if ($submit($owner, $property) === PropertyStatus::Live) {
            Inertia::flash('wentLive', true);

            return to_route('property.dashboard', $property);
        }

        return to_route('property.onboarding.show', ['property' => $property, 'step' => Step::Review]);
    }

    public function withdraw(Request $request, Property $property, DecideGoLive $decide): RedirectResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $decide($owner, $property, GoLiveDecision::Withdrawn);

        return to_route('property.onboarding.show', ['property' => $property, 'step' => Step::Review]);
    }
}
