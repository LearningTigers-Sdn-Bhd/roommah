<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Data\Rates\CompanyRateData;
use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Models\Companies\Company;
use App\Models\Rates\RatePlan;
use Illuminate\Database\Eloquent\Builder;

/**
 * The active rate plans a company can use, for the read-only Rates tab of its city ledger page.
 */
final class CompanyRatePlans
{
    /**
     * @return list<CompanyRateData>
     */
    public function forCompany(Company $company): array
    {
        $plans = RatePlan::query()
            ->where('rate_plans.property_id', $company->property_id)
            ->active()
            ->whereIn('company_market', CompanyRateMarket::valuesOfferedTo($company->market))
            ->where(static fn (Builder $query) => $query
                ->where('company_access', CompanyAccess::All->value)
                ->orWhere(static fn (Builder $selected) => $selected
                    ->where('company_access', CompanyAccess::Selected->value)
                    ->whereHas('companies', static fn (Builder $rows) => $rows->where('companies.id', $company->id))))
            ->with(['roomTypes:id,name', 'companies' => static fn ($rows) => $rows->where('companies.id', $company->id)])
            ->ordered()
            ->get();

        return array_values($plans->map(static function (RatePlan $plan): CompanyRateData {
            $pivot = $plan->companies->first()?->getRelationValue('pivot');
            $selected = $plan->company_access === CompanyAccess::Selected;

            return CompanyRateData::fromPlan(
                $plan,
                $selected ? (bool) $pivot?->getAttribute('at_desk') : $plan->company_at_desk,
                $selected ? (bool) $pivot?->getAttribute('in_portal') : $plan->company_in_portal,
                array_values($plan->roomTypes->pluck('name')->all()),
            );
        })->all());
    }
}
