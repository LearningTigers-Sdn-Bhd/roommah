<?php

declare(strict_types=1);

namespace App\Http\Controllers\Onboarding;

use App\Actions\Companies\CreateCompany;
use App\Actions\Companies\UpdateCompany;
use App\Http\Controllers\CityLedger\CompanyController;
use App\Http\Requests\Companies\CompanyRequest;
use App\Models\Companies\Company;
use App\Models\Property\Property;
use Illuminate\Http\RedirectResponse;

final class CompanySetupController
{
    public function store(CompanyRequest $request, Property $property, CreateCompany $createCompany, CompanyController $settings): RedirectResponse
    {
        return $settings->store($request, $property, $createCompany);
    }

    public function update(CompanyRequest $request, Property $property, Company $company, UpdateCompany $updateCompany, CompanyController $settings): RedirectResponse
    {
        return $settings->update($request, $property, $company, $updateCompany);
    }
}
