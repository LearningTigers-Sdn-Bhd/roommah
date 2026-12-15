<?php

declare(strict_types=1);

namespace App\Services\Portal;

use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Enums\Rates\PricingBasis;
use App\Models\Companies\Company;
use App\Models\Rates\RatePlan;
use App\Models\Rooms\RoomType;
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
     * @return list<array{id: int, name: string, room_types: list<array{id: int, name: string}>}>
     */
    public function options(Company $company): array
    {
        return array_values($this->visibleTo($company)
            ->with(['roomTypes' => static fn ($rooms) => $rooms->where('room_types.property_id', $company->property_id)
                ->select(['room_types.id', 'room_types.name'])->orderBy('room_types.name')])
            ->ordered()
            ->get()
            ->map(static fn (RatePlan $plan): array => [
                'id' => $plan->id,
                'name' => $plan->name,
                'room_types' => array_values($plan->roomTypes->map(static fn (RoomType $room): array => [
                    'id' => $room->id, 'name' => $room->name,
                ])->all()),
            ])
            ->all());
    }

    public function isVisible(Company $company, int $ratePlanId): bool
    {
        return $this->visibleTo($company)->whereKey($ratePlanId)->exists();
    }
}
