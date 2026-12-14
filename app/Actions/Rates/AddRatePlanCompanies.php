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
 * Adds active companies of the plan's property to a plan that is limited to selected companies.
 */
final class AddRatePlanCompanies
{
    /**
     * @param  list<int>  $companyIds
     */
    public function __invoke(User $actor, RatePlan $ratePlan, array $companyIds, bool $atDesk = true, bool $inPortal = true): void
    {
        $wanted = array_values(array_unique(array_map(intval(...), $companyIds)));

        DB::transaction(function () use ($actor, $ratePlan, $wanted, $atDesk, $inPortal): void {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(__('This rate plan is archived. Restore it first.'), 'plan_closed');
            }

            if ($locked->company_access !== CompanyAccess::Selected) {
                throw ActionRefused::because(
                    __('Save the plan as Only these companies before adding companies.'),
                    'not_selected',
                );
            }

            $active = Company::query()
                ->where('property_id', $locked->property_id)
                ->where('status', CompanyStatus::Active)
                ->whereIn('id', $wanted)
                ->pluck('id')
                ->map(intval(...))
                ->all();

            if ($wanted === [] || count($active) !== count($wanted)) {
                throw ActionRefused::because(
                    __('One or more companies are not active at this property.'),
                    'company_unavailable',
                );
            }

            $listed = $locked->companies()->pluck('companies.id')->map(intval(...))->all();
            $added = array_values(array_diff($active, $listed));

            if ($added === []) {
                return;
            }

            $locked->companies()->attach(array_fill_keys($added, ['at_desk' => $atDesk, 'in_portal' => $inPortal]));

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.companies_added')
                ->withProperties(['property_id' => $locked->property_id, 'company_ids' => $added])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Companies added to rate plan');
        });
    }
}
