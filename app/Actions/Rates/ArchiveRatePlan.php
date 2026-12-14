<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Rates\Contracts\RatePlanArchiveGuard;
use App\Services\Rates\RatePlanCoverage;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

final class ArchiveRatePlan
{
    public function __construct(
        private RatePlanCoverage $coverage,
        private RatePlanArchiveGuard $channelGuard,
    ) {}

    /**
     * Archive a rate plan while keeping its links and historical prices intact.
     */
    public function __invoke(User $actor, RatePlan $ratePlan): void
    {
        DB::transaction(function () use ($actor, $ratePlan): void {
            Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(
                    __(':name is already archived.', ['name' => $locked->name]),
                    'rate_plan_already_archived',
                );
            }

            $followerNames = $locked->derivedPlans()->active()->ordered()->pluck('name')->all();

            if ($followerNames !== []) {
                throw ActionRefused::because(
                    __(':names follow this plan.', ['names' => Arr::join($followerNames, ', ', __(' and '))]),
                    'rate_plan_has_followers',
                );
            }

            $channelMessage = $this->channelGuard->blocker($locked);

            if ($channelMessage !== null) {
                throw ActionRefused::because($channelMessage, 'rate_plan_on_channel');
            }

            $coverageMessage = $this->coverage->message($locked);

            if ($coverageMessage !== null) {
                throw ActionRefused::because($coverageMessage, 'room_type_stranded');
            }

            $locked->forceFill(['archived_at' => now()])->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.archived')
                ->withProperties(['property_id' => $locked->property_id])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Rate plan archived');
        });
    }
}
