<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyStatus;
use App\Exceptions\ActionRefused;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Replaces the companies listed on a selected-companies rate plan. Only active companies of the same property
 * may be linked. Rows that stay keep their front desk and portal switches.
 */
final class SyncRatePlanCompanies
{
    /**
     * @param  list<int>  $companyIds
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $companyIds): void
    {
        $wanted = array_values(array_unique(array_map(intval(...), $companyIds)));

        DB::transaction(function () use ($actor, $ratePlan, $wanted): void {
            $locked = RatePlan::query()->where('property_id', $ratePlan->property_id)->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(__('This rate plan is archived. Restore it first.'), 'plan_closed');
            }

            if ($locked->company_access !== CompanyAccess::Selected) {
                throw ActionRefused::because(__('This rate is not limited to selected companies.'), 'not_selected');
            }

            $before = $locked->companies()->pluck('companies.id')->map(intval(...))->all();

            // A company suspended after it was listed keeps its row; only a new link must be active.
            $active = Company::query()
                ->where('property_id', $locked->property_id)
                ->where(static fn ($query) => $query->where('status', CompanyStatus::Active)->orWhereIn('id', $before))
                ->whereIn('id', $wanted)
                ->pluck('id')
                ->map(intval(...))
                ->all();

            if (count($active) !== count($wanted)) {
                throw ActionRefused::because(
                    __('One or more companies are not active at this property.'),
                    'company_unavailable',
                );
            }

            $locked->companies()->detach(array_values(array_diff($before, $active)));

            $attached = array_values(array_intersect($active, $before));
            $new = array_values(array_diff($active, $attached));

            if ($new !== []) {
                $locked->companies()->attach(array_fill_keys($new, ['at_desk' => true, 'in_portal' => true]));
            }

            if ($before === $active) {
                return;
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.companies_synced')
                ->withProperties(['property_id' => $locked->property_id, 'company_ids' => $active])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Rate plan companies saved');
        });
    }
}
