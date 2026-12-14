<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Events\Rates\RatePlanStructureChanged;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Models\User;
use App\Services\Rates\DerivedRatePlans;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

final class RestoreRatePlan
{
    public function __construct(private DerivedRatePlans $derivedPlans) {}

    /**
     * Bring an archived plan back at the end of the active list.
     */
    public function __invoke(User $actor, RatePlan $ratePlan): void
    {
        try {
            DB::transaction(function () use ($actor, $ratePlan): void {
                Property::query()->lockForUpdate()->findOrFail($ratePlan->property_id);
                $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

                if ($locked->archived_at === null) {
                    throw ActionRefused::because(
                        __(':name is already active.', ['name' => $locked->name]),
                        'rate_plan_already_active',
                    );
                }

                if ($locked->parent_rate_plan_id !== null) {
                    $parent = RatePlan::query()->where('property_id', $locked->property_id)->find($locked->parent_rate_plan_id);

                    if ($parent === null || $parent->archived_at !== null) {
                        throw ActionRefused::because(
                            __(':name follows an archived plan. Restore its parent plan first.', ['name' => $locked->name]),
                            'parent_rate_plan_archived',
                        );
                    }

                    if (! $this->derivedPlans->eligibleParents($locked)->contains('id', $parent->id)) {
                        throw ActionRefused::because(
                            __('Restore the parent’s independent pricing and room-type coverage before restoring this plan.'),
                            'parent_ineligible',
                        );
                    }
                }

                $nameTaken = RatePlan::query()
                    ->where('property_id', $locked->property_id)
                    ->active()
                    ->whereRaw('lower(name) = ?', [mb_strtolower($locked->name)])
                    ->exists();

                if ($nameTaken) {
                    throw ActionRefused::because(
                        __(':name cannot be restored. Another rate plan uses the same name.', ['name' => $locked->name]),
                        'rate_plan_name_taken',
                    );
                }

                $locked->forceFill([
                    'archived_at' => null,
                    'position' => ((int) RatePlan::query()->where('property_id', $locked->property_id)->max('position')) + 1,
                ])->save();

                activity()
                    ->performedOn($locked)
                    ->causedBy($actor)
                    ->event('rate_plan.restored')
                    ->withProperties(['property_id' => $locked->property_id])
                    ->tap(static function (Activity $activity) use ($locked): void {
                        $activity->property_id = $locked->property_id;
                    })
                    ->log('Rate plan restored');

                RatePlanStructureChanged::dispatch($locked->property_id);
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ActionRefused::because(
                __('This rate plan cannot be restored. Another rate plan uses the same name.'),
                'rate_plan_name_taken',
            );
        }
    }
}
