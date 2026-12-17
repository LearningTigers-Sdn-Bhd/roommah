<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Onboarding\DecideGoLive;
use App\Data\Property\CurrentPropertyData;
use App\Enums\Onboarding\GoLiveDecision;
use App\Enums\Property\PropertyStatus;
use App\Http\Requests\Onboarding\ApproveGoLiveRequest;
use App\Http\Requests\Onboarding\RejectGoLiveRequest;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Onboarding\GoLiveReviews;
use App\Services\Onboarding\OnboardingProgress;
use App\Services\Property\PropertyNavigation;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class AdminGoLiveReviewController
{
    public function show(Property $property, GoLiveReviews $reviews, OnboardingProgress $progress, PropertyToday $today, PropertyNavigation $navigation): Response|RedirectResponse
    {
        if ($property->status !== PropertyStatus::PendingApproval) {
            return to_route('admin.properties.show', $property);
        }

        return Inertia::render('admin/properties/go-live-review', [
            'propertyNav' => $navigation->for($property),
            'property' => CurrentPropertyData::fromProperty($property),
            'progress' => $progress($property),
            'review' => $reviews->latest($property),
            'today' => $today->date($property)->toDateString(),
        ]);
    }

    public function approve(ApproveGoLiveRequest $request, Property $property, DecideGoLive $decide): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $decide($actor, $property, GoLiveDecision::Approved, $request->validated('opening_date'));

        return to_route('admin.properties.show', $property);
    }

    public function reject(RejectGoLiveRequest $request, Property $property, DecideGoLive $decide): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $decide($actor, $property, GoLiveDecision::Rejected, note: $request->validated('note'), flags: $request->validated('flags', []));

        return to_route('admin.properties.show', $property);
    }
}
