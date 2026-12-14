<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Companies\CompanyAccess;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Turns the front desk or portal switch of one listed company on a selected-companies rate plan.
 */
final class UpdateRatePlanCompanySwitch
{
    public function __invoke(User $actor, RatePlan $ratePlan, int $companyId, bool $atDesk, bool $inPortal): void
    {
        if (! $atDesk && ! $inPortal) {
            throw ActionRefused::because(
                __('Turn on at least the front desk or the portal for this company.'),
                'nothing_on',
            );
        }

        DB::transaction(function () use ($actor, $ratePlan, $companyId, $atDesk, $inPortal): void {
            $locked = RatePlan::query()->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null) {
                throw ActionRefused::because(__('This rate plan is archived. Restore it first.'), 'plan_closed');
            }

            if ($locked->company_access !== CompanyAccess::Selected) {
                throw ActionRefused::because(
                    __('This rate is not limited to selected companies.'),
                    'not_selected',
                );
            }

            $updated = $locked->companies()
                ->where('companies.id', $companyId)
                ->where('companies.property_id', $locked->property_id)
                ->update(['company_rate_plans.at_desk' => $atDesk, 'company_rate_plans.in_portal' => $inPortal]);

            if ($updated === 0) {
                throw ActionRefused::because(
                    __('This company is not listed on the rate plan.'),
                    'company_not_listed',
                );
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.company_switch_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'company_id' => $companyId,
                    'at_desk' => $atDesk,
                    'in_portal' => $inPortal,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Rate plan company switch updated');
        });
    }
}
