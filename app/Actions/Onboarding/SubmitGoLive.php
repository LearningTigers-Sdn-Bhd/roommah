<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Actions\BusinessDates\MakePropertyLive;
use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Onboarding\GoLiveReview;
use App\Models\Platform\Activity;
use App\Models\Platform\PlatformSetting;
use App\Models\Property\Property;
use App\Models\User;
use App\Notifications\Onboarding\GoLiveReviewNotice;
use App\Services\Onboarding\GoLiveReviews;
use Illuminate\Support\Facades\DB;

final class SubmitGoLive
{
    public function __construct(
        private readonly GoLiveReviews $reviews,
        private readonly MakePropertyLive $makeLive,
    ) {}

    public function __invoke(User $owner, Property $property): PropertyStatus
    {
        return DB::transaction(function () use ($owner, $property): PropertyStatus {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);

            if ($locked->status !== PropertyStatus::Onboarding) {
                throw ActionRefused::because(__('Setup is already submitted or closed. Refresh the property to see its status.'), 'setup_already_submitted', 409);
            }

            $this->reviews->ensureReady($locked);
            if (! PlatformSetting::query()->findOrFail(1)->require_go_live_approval) {
                return ($this->makeLive)($owner, $locked)->status;
            }

            $review = GoLiveReview::query()->create(['property_id' => $locked->id, 'submitted_by' => $owner->id, 'submitted_at' => now()]);
            $locked->forceFill(['status' => PropertyStatus::PendingApproval])->save();
            activity()->performedOn($locked)->causedBy($owner)->event('onboarding.go-live-requested')
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })->withProperties(['review_id' => $review->id])->log('Go-live review requested');

            foreach (User::query()->where('is_admin', true)->whereNull('deactivated_at')->lazyById() as $admin) {
                $admin->notify(new GoLiveReviewNotice($locked));
            }

            return PropertyStatus::PendingApproval;
        });
    }
}
