<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Models\Companies\Company;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Saves the tax numbers and billing address as hotel staff. Returns false, without saving, when the
 * company manages them itself in the portal.
 */
final class UpdateCompanyBilling
{
    public function __construct(private UpdateCompany $updateCompany) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated tax and billing address fields.
     */
    public function __invoke(User $actor, Company $company, array $attributes): bool
    {
        return DB::transaction(function () use ($actor, $company, $attributes): bool {
            $locked = Company::query()->where('property_id', $company->property_id)->lockForUpdate()->findOrFail($company->id);

            if ($locked->profile_managed_by_company) {
                return false;
            }

            ($this->updateCompany)($actor, $locked, $attributes);

            return true;
        });
    }
}
