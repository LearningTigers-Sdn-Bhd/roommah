<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Data\Onboarding\GoLiveReviewData;
use App\Enums\Onboarding\Step;
use App\Exceptions\ActionRefused;
use App\Models\Onboarding\GoLiveReview;
use App\Models\Property\Property;
use App\Services\Staff\PropertyOwners;
use Illuminate\Support\Facades\DB;

final class GoLiveReviews
{
    public function __construct(
        private readonly OnboardingProgress $progress,
        private readonly PropertyOwners $owners,
    ) {}

    public function latest(Property $property): ?GoLiveReviewData
    {
        $review = GoLiveReview::forProperty($property)->latest('id')->first();

        if ($review === null) {
            return null;
        }

        return new GoLiveReviewData(
            $review->submitted_at->toIso8601String(),
            $review->decision,
            $review->note,
            $review->decided_at?->toIso8601String(),
            $review->opening_date?->toDateString(),
            array_values(DB::table('go_live_review_flags')->where('go_live_review_id', $review->id)->orderBy('step')->pluck('step')->map(strval(...))->all()),
        );
    }

    public function ensureReady(Property $property): void
    {
        if (! $this->owners->hasActiveOwner($property)) {
            throw ActionRefused::because(__('The property needs an active Owner. Ask the Owner to accept their invitation.'), 'property_has_no_owner');
        }

        $progress = ($this->progress)($property);
        if ($progress->current !== Step::Review) {
            throw ActionRefused::because(__('Finish :step before going live.', ['step' => $progress->current->label()]), 'setup_incomplete');
        }
    }
}
