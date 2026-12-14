<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Enums\Rates\PricingBasis;
use App\Models\Companies\Company;
use App\Models\Rates\RatePlan;
use Illuminate\Database\Eloquent\Builder;

/**
 * Which active nightly rate plans a company sees in the portal: All companies with Portal on, or Only these
 * companies where its row has Portal on, and a market open to the company. Everyone and day-use plans are never
 * offered. Reads only.
 */
final class PortalRatePlans
{
    /**
     * @return Builder<RatePlan>
     */
    public function visibleTo(Company $company): Builder
    {
        return RatePlan::query()
            ->where('rate_plans.property_id', $company->property_id)
            ->active()
            ->where('rate_plans.pricing_basis', '<>', PricingBasis::DayUse->value)
            ->whereIn('rate_plans.company_market', CompanyRateMarket::valuesOfferedTo($company->market))
            ->where(static fn (Builder $plans) => $plans
                ->where(static fn (Builder $open) => $open
                    ->where('rate_plans.company_access', CompanyAccess::All->value)
                    ->where('rate_plans.company_in_portal', true))
                ->orWhere(static fn (Builder $selected) => $selected
                    ->where('rate_plans.company_access', CompanyAccess::Selected->value)
                    ->whereHas('companies', static fn (Builder $links) => $links
                        ->where('companies.id', $company->id)
                        ->where('company_rate_plans.in_portal', true))));
    }

    /**
     * @return list<array{id: int, name: string, room_type_ids: list<int>}>
     */
    public function options(Company $company): array
    {
        return array_values($this->visibleTo($company)
            ->with('roomTypes:id')
            ->ordered()
            ->get()
            ->map(static fn (RatePlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'room_type_ids' => array_values($plan->roomTypes->pluck('id')->map(intval(...))->all()),
            ])
            ->all());
    }

    public function isVisible(Company $company, int $ratePlanId): bool
    {
        return $this->visibleTo($company)->whereKey($ratePlanId)->exists();
    }
}
