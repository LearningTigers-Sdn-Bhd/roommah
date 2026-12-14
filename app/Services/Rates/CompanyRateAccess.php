<?php

declare(strict_types=1);

namespace App\Services\Rates;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyMarket;
use App\Enums\Companies\CompanyRateMarket;
use App\Models\Companies\Company;
use App\Models\Rates\RatePlan;
use Illuminate\Support\Facades\DB;

/**
 * Whether a company (or no company) may use a rate plan, from the plan's "Who can use this rate" and market.
 * Reads only. See docs/15-city-ledger/01-companies.md.
 */
final class CompanyRateAccess
{
    /**
     * Whether a booking with this company (null for a walk-in) may use the plan at the front desk.
     */
    public function deskAllows(RatePlan $ratePlan, ?int $companyId): bool
    {
        return match ($ratePlan->company_access) {
            CompanyAccess::Everyone => true,
            CompanyAccess::All => $companyId !== null && $ratePlan->company_at_desk && $this->marketAllows($ratePlan, $companyId),
            CompanyAccess::Selected => $companyId !== null && $this->listed($ratePlan, $companyId, 'at_desk') && $this->marketAllows($ratePlan, $companyId),
        };
    }

    /**
     * Whether the plan stays usable when a reservation's company changes, at the desk or in the portal.
     */
    public function usableBy(RatePlan $ratePlan, ?int $companyId): bool
    {
        return match ($ratePlan->company_access) {
            CompanyAccess::Everyone => true,
            CompanyAccess::All => $companyId !== null && $this->marketAllows($ratePlan, $companyId),
            CompanyAccess::Selected => $companyId !== null && $this->listed($ratePlan, $companyId) && $this->marketAllows($ratePlan, $companyId),
        };
    }

    /**
     * Whether a company may use the plan in the company portal.
     */
    public function portalAllows(RatePlan $ratePlan, Company $company): bool
    {
        if ($ratePlan->pricing_basis->value === 'day_use' || ! $this->marketAllows($ratePlan, $company->id)) {
            return false;
        }

        return match ($ratePlan->company_access) {
            CompanyAccess::Everyone => false,
            CompanyAccess::All => $ratePlan->company_in_portal,
            CompanyAccess::Selected => $this->listed($ratePlan, $company->id, 'in_portal'),
        };
    }

    /**
     * The ids of the companies a plan lists, by switch.
     *
     * @return list<int>
     */
    public function listedCompanyIds(RatePlan $ratePlan, ?string $switch = null): array
    {
        return array_values(DB::table('company_rate_plans')
            ->where('rate_plan_id', $ratePlan->id)
            ->when($switch !== null, static fn ($query) => $query->where($switch, true))
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all());
    }

    private function marketAllows(RatePlan $ratePlan, int $companyId): bool
    {
        if ($ratePlan->company_market === CompanyRateMarket::All) {
            return true;
        }

        $market = DB::table('companies')->where('id', $companyId)->value('market');

        return $ratePlan->company_market->offersTo($market === null ? null : CompanyMarket::from((string) $market));
    }

    private function listed(RatePlan $ratePlan, int $companyId, ?string $switch = null): bool
    {
        return DB::table('company_rate_plans')
            ->where('rate_plan_id', $ratePlan->id)
            ->where('company_id', $companyId)
            ->when($switch !== null, static fn ($query) => $query->where($switch, true))
            ->exists();
    }
}
