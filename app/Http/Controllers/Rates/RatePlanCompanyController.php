<?php

declare(strict_types=1);

namespace App\Http\Controllers\Rates;

use App\Actions\Rates\SetRatePlanCompanyAccess;
use App\Actions\Rates\UpdateRatePlanCompanySwitch;
use App\Enums\Companies\CompanyAccess;
use App\Enums\Companies\CompanyRateMarket;
use App\Enums\Companies\CompanyStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Rates\RatePlanCompanyAccessRequest;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use App\Models\Rates\RatePlan;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Who can use one rate plan: everyone, all companies or the companies listed on the plan, per desk and portal.
 */
final class RatePlanCompanyController extends Controller
{
    public function show(Property $property, RatePlan $ratePlan): Response
    {
        $ratePlan->load(['companies' => static fn ($rows) => $rows->orderBy('name')]);

        return Inertia::render('settings/rate-plans/companies', [
            'ratePlan' => ['id' => $ratePlan->id, 'name' => $ratePlan->name, 'derived' => $ratePlan->parent_rate_plan_id !== null],
            'access' => $ratePlan->company_access->value,
            'atDesk' => $ratePlan->company_at_desk,
            'inPortal' => $ratePlan->company_in_portal,
            'market' => $ratePlan->company_market->value,
            'accesses' => CompanyAccess::options(),
            'markets' => CompanyRateMarket::options(),
            'companies' => array_values($ratePlan->companies->map(static fn (Company $company): array => [
                'id' => $company->id,
                'name' => $company->name,
                'at_desk' => (bool) $company->getRelationValue('pivot')?->getAttribute('at_desk'),
                'in_portal' => (bool) $company->getRelationValue('pivot')?->getAttribute('in_portal'),
            ])->all()),
            'available' => Company::query()
                ->where('property_id', $property->id)
                ->where('status', CompanyStatus::Active->value)
                ->ordered()
                ->get(['id', 'name'])
                ->map(static fn (Company $company): array => ['id' => $company->id, 'name' => $company->name])
                ->all(),
        ]);
    }

    public function update(
        RatePlanCompanyAccessRequest $request,
        Property $property,
        RatePlan $ratePlan,
        SetRatePlanCompanyAccess $setAccess,
    ): RedirectResponse {
        $validated = $request->validated();

        $setAccess(
            $request->user(),
            $ratePlan,
            CompanyAccess::from((string) $validated['company_access']),
            (bool) ($validated['company_at_desk'] ?? true),
            (bool) ($validated['company_in_portal'] ?? true),
            CompanyRateMarket::tryFrom((string) ($validated['company_market'] ?? '')),
            array_values(array_map(intval(...), $validated['company_ids'] ?? [])),
        );

        Toast::success(__('Rate company access saved.'));

        return back();
    }

    public function switchCompany(
        Request $request,
        Property $property,
        RatePlan $ratePlan,
        Company $company,
        UpdateRatePlanCompanySwitch $switch,
    ): RedirectResponse {
        $request->validate([
            'at_desk' => ['required', 'boolean'],
            'in_portal' => ['required', 'boolean'],
        ]);

        $switch($request->user(), $ratePlan, $company->id, $request->boolean('at_desk'), $request->boolean('in_portal'));

        Toast::success(__('Company switches saved.'));

        return back();
    }
}
