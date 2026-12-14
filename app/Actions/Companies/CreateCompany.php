<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Events\Companies\CompanyCreated;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates one Active company of the property, inside the caller's transaction when it has one.
 */
final class CreateCompany
{
    /**
     * @param  array<string, mixed>  $attributes  Validated company fields.
     */
    public function __invoke(User $actor, Property $property, array $attributes, ?string $portalEmail = null, string $errorKey = 'portal_email'): Company
    {
        return DB::transaction(function () use ($actor, $property, $attributes, $portalEmail, $errorKey): Company {
            $company = new Company($attributes);
            $company->property_id = $property->id;
            $company->status = CompanyStatus::Active;
            $this->save($company);

            activity()
                ->performedOn($company)
                ->causedBy($actor)
                ->event('company.created')
                ->withProperties(['property_id' => $property->id, 'name' => $company->name])
                ->tap(static function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Company created');

            CompanyCreated::dispatch($actor, $company, $portalEmail, $errorKey);

            return $company;
        });
    }

    /**
     * The unique index is the guard, so a name taken at the same moment is a field error instead of a 500.
     */
    public function save(Company $company): void
    {
        try {
            $company->save();
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'name' => __('A company with this name already exists at this property.'),
            ]);
        }
    }
}
