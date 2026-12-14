<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Actions\BusinessDates\MakePropertyLive;
use App\Enums\Onboarding\GoLiveDecision;
use App\Enums\Property\PropertyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Onboarding\GoLiveReview;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use App\Notifications\Onboarding\GoLiveRejected;
use App\Services\BusinessDates\PropertyToday;
use App\Services\Onboarding\GoLiveReviews;
use App\Services\Staff\PropertyOwners;
use Illuminate\Support\Facades\DB;

final class DecideGoLive
{
    public function __construct(
        private readonly GoLiveReviews $reviews,
        private readonly MakePropertyLive $makeLive,
        private readonly PropertyToday $today,
        private readonly PropertyOwners $owners,
    ) {}

    /** @param list<string> $flags */
    public function __invoke(User $actor, Property $property, GoLiveDecision $decision, ?string $date = null, ?string $note = null, array $flags = []): void
    {
        DB::transaction(function () use ($actor, $property, $decision, $date, $note, $flags): void {
            $locked = Property::query()->lockForUpdate()->findOrFail($property->id);
            $review = GoLiveReview::forProperty($locked)->whereNull('decision')->lockForUpdate()->first();

            if ($locked->status !== PropertyStatus::PendingApproval || $review === null) {
                throw ActionRefused::because(__('No request is waiting for a decision. Refresh the property to see its status.'), 'review_not_pending', 409);
            }

            if ($decision === GoLiveDecision::Approved) {
                $this->reviews->ensureReady($locked);
                $today = $this->today->date($locked);
                $openingDate = $date === null ? $today : $today->setDateFrom($date);
                ($this->makeLive)($actor, $locked, $openingDate);
                $date = $openingDate->toDateString();
            } else {
                $locked->forceFill(['status' => PropertyStatus::Onboarding, 'onboarding_last_activity_at' => now(), 'onboarding_reminder_stage' => 0])->save();
            }

            $review->update(['decision' => $decision, 'decided_by' => $actor->id, 'decided_at' => now(), 'opening_date' => $date, 'note' => $note]);
            if ($decision === GoLiveDecision::Rejected) {
                $this->recordRejection($locked, $review, $flags);
            }

            activity()->performedOn($locked)->causedBy($actor)->event('onboarding.go-live-'.$decision->value)
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->id;
                })->withProperties(['review_id' => $review->id])->log('Go-live review decided');
        });
    }

    /** @param list<string> $flags */
    private function recordRejection(Property $property, GoLiveReview $review, array $flags): void
    {
        if ($flags !== []) {
            DB::table('go_live_review_flags')->insert(array_map(static fn (string $step): array => [
                'go_live_review_id' => $review->id, 'step' => $step,
            ], $flags));
        }

        $this->owners->firstFor($property)?->notify(new GoLiveRejected($property));
    }
}
