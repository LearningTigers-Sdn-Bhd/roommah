<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Enums\Rates\PricingBasis;
use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Rates\RatePlan;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Sets who can use a rate plan: everyone, every company, or only listed companies. Selected stays only for a
 * derived plan of the same property. The market limits the plan to local or international companies.
 */
final class SetRatePlanCompanyAccess
{
    public function __construct(private SyncRatePlanCompanies $syncCompanies) {}

    /**
     * @param  list<int>|null  $companyIds  The companies of a selected plan; null leaves the list alone.
     */
    public function __invoke(
        User $actor,
        RatePlan $ratePlan,
        CompanyAccess $access,
        bool $atDesk = true,
        bool $inPortal = true,
        ?CompanyRateMarket $market = null,
        ?array $companyIds = null,
    ): void {
        DB::transaction(function () use ($actor, $ratePlan, $access, $atDesk, $inPortal, $market, $companyIds): void {
            $locked = RatePlan::query()->where('property_id', $ratePlan->property_id)->lockForUpdate()->findOrFail($ratePlan->id);

            if ($locked->archived_at !== null || $locked->pricing_basis === PricingBasis::DayUse) {
                throw ActionRefused::because(
                    __('An archived or day-use rate plan cannot change who may use it.'),
                    'plan_closed',
                );
            }

            if ($access === CompanyAccess::Selected && $locked->parent_rate_plan_id === null) {
                throw ActionRefused::because(
                    __('Only a derived rate plan can be limited to selected companies.'),
                    'selected_requires_derived',
                );
            }

            if ($access === CompanyAccess::All && ! $atDesk && ! $inPortal) {
                throw ActionRefused::because(
                    __('Turn on at least the front desk or the portal for an all-companies rate.'),
                    'nothing_on',
                );
            }

            $before = [
                'access' => $locked->company_access->value,
                'at_desk' => $locked->company_at_desk,
                'in_portal' => $locked->company_in_portal,
                'market' => $locked->company_market->value,
            ];

            $locked->company_access = $access;
            $locked->company_market = $access === CompanyAccess::Everyone
                ? CompanyRateMarket::All
                : ($market ?? $locked->company_market);

            if ($access === CompanyAccess::All) {
                $locked->company_at_desk = $atDesk;
                $locked->company_in_portal = $inPortal;
            }

            $changed = $locked->isDirty();
            $locked->save();

            // In the same transaction, so a refused list never leaves the plan half changed.
            if ($access === CompanyAccess::Selected && $companyIds !== null) {
                ($this->syncCompanies)($actor, $locked, $companyIds);
            }

            if (! $changed) {
                return;
            }

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('rate_plan.company_access_updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'from' => $before,
                    'to' => [
                        'access' => $access->value,
                        'at_desk' => $locked->company_at_desk,
                        'in_portal' => $locked->company_in_portal,
                        'market' => $locked->company_market->value,
                    ],
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Rate plan company access updated');
        });
    }
}
