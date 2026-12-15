<?php

declare(strict_types=1);

namespace App\Http\Controllers\CityLedger;

use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\UpdateCompany;
use App\Data\Companies\CompanyData;
use App\Data\Companies\CompanyRowData;
use App\Enums\Companies\CompanyMarket;
use App\Enums\Companies\CompanyType;
use App\Http\Controllers\Controller;
use App\Http\Requests\CityLedger\ListFilterRequest;
use App\Http\Requests\Companies\CompanyRequest;
use App\Models\Companies\Company;
use App\Models\Companies\CompanyUser;
use App\Models\Property\Property;
use App\Models\User;
use App\Services\CityLedger\CreditExposure;
use App\Services\Rates\CompanyRatePlans;
use App\Support\SearchPattern;
use App\Support\Toast;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The property's companies: the list, one company page, and the create and edit saves.
 */
final class CompanyController extends Controller
{
    public function index(ListFilterRequest $request, Property $property, CreditExposure $creditExposure): Response
    {
        $status = $request->filter('status');
        $search = $request->filter('search');

        $companies = Company::query()
            ->where('property_id', $property->id)
            ->when($status !== '', static fn ($query) => $query->where('status', $status))
            ->when($search !== '', static fn ($query) => $query->whereRaw('lower(name) like ?', [SearchPattern::contains(mb_strtolower($search))]))
            ->ordered()
            ->get();

        $figures = $creditExposure->forCompanies($companies);

        return Inertia::render('city-ledger/companies/index', [
            'companies' => $companies->map(static fn (Company $company): CompanyRowData => CompanyRowData::fromCompany(
                $company,
                $creditExposure->isOverLimit($figures[$company->id]),
            ))->all(),
            'types' => CompanyType::options(),
            'markets' => CompanyMarket::options(),
            'filters' => ['status' => $status, 'search' => $search],
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function show(Property $property, Company $company, CompanyRatePlans $companyRatePlans, CreditExposure $creditExposure): Response
    {
        $login = CompanyUser::query()
            ->open()
            ->where('property_id', $property->id)
            ->where('company_id', $company->id)
            ->with('user:id,email')
            ->first();

        return Inertia::render('city-ledger/companies/show', [
            'company' => CompanyData::fromCompany($company, $login?->user?->email),
            'portalStatus' => $login?->status->label(),
            'invitationExpired' => $login !== null && ! $login->isActive() && ! $login->invitationUsable(),
            'rates' => $companyRatePlans->forCompany($company),
            'exposure' => $creditExposure->forCompany($company),
            'types' => CompanyType::options(),
            'markets' => CompanyMarket::options(),
            'currency' => (string) ($property->settings()->value('currency') ?? 'MYR'),
        ]);
    }

    public function store(CompanyRequest $request, Property $property, CreateCompany $createCompany): RedirectResponse
    {
        /** @var User $actor */
        $actor = $request->user();
        $company = $createCompany($actor, $property, $request->companyAttributes(), $request->validated('portal_email'));

        Toast::success(__(':name added.', ['name' => $company->name]));

        return to_route('finance.city-ledger.companies.show', ['property' => $property->code, 'company' => $company->id]);
    }

    public function update(
        CompanyRequest $request,
        Property $property,
        Company $company,
        UpdateCompany $updateCompany,
    ): RedirectResponse {
        /** @var User $actor */
        $actor = $request->user();
        $updateCompany($actor, $company, $request->companyAttributes());

        Toast::success(__('Company saved.'));

        return back();
    }
}
