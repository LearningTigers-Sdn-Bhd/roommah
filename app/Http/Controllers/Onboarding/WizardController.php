<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\SetStepSkip;
use App\Data\Property\CurrentPropertyData;
use App\Enums\Onboarding\Step;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Onboarding\OnboardingProgress;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WizardController extends Controller
{
    public function show(Property $property, OnboardingProgress $progress, ?Step $step = null): Response
    {
        $setup = $progress($property);

        return Inertia::render('onboarding/wizard', [
            'property' => CurrentPropertyData::fromProperty($property),
            'selectedStep' => $step ?? $setup->current,
            'progress' => $setup,
        ]);
    }

    public function skip(Request $request, Property $property, Step $step, SetStepSkip $setSkip): RedirectResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $setSkip($property, $owner, $step, true);

        return to_route('property.onboarding.show', ['property' => $property, 'step' => $step]);
    }

    public function unskip(Request $request, Property $property, Step $step, SetStepSkip $setSkip): RedirectResponse
    {
        /** @var User $owner */
        $owner = $request->user();
        $setSkip($property, $owner, $step, false);

        return to_route('property.onboarding.show', ['property' => $property, 'step' => $step]);
    }
}
