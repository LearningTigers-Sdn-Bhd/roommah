<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\SetStepSkip;
use App\Data\Property\CurrentPropertyData;
use App\Enums\Onboarding\Step;
use App\Enums\Property\PropertyStatus;
use App\Http\Controllers\Controller;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\Channels\OtaAccounts;
use App\Services\Onboarding\GoLiveReviews;
use App\Services\Onboarding\OnboardingProgress;
use App\Services\Platform\PlatformSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WizardController extends Controller
{
    public function show(Property $property, OnboardingProgress $progress, GoLiveReviews $reviews, PlatformSettings $settings, OtaAccounts $accounts, ?Step $step = null): Response
    {
        $setup = $progress($property);

        return Inertia::render('onboarding/wizard', [
            'property' => CurrentPropertyData::fromProperty($property),
            'selectedStep' => $step ?? ($property->status === PropertyStatus::PendingApproval ? Step::Review : $setup->current),
            'readOnly' => $property->status === PropertyStatus::PendingApproval,
            'requireApproval' => $settings->current()->require_go_live_approval,
            'review' => $reviews->latest($property),
            'progress' => $setup,
            'ota' => ($step ?? $setup->current) === Step::Review || ($step === null && $property->status === PropertyStatus::PendingApproval) ? $accounts->for($property) : null,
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
