<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Makes a suspended company Active again. Returns false when it is already active.
 */
final class ReactivateCompany
{
    public function __invoke(User $actor, Company $company): bool
    {
        return DB::transaction(function () use ($actor, $company): bool {
            $locked = Company::query()->where('property_id', $company->property_id)->lockForUpdate()->findOrFail($company->id);
            $previous = $locked->status;

            if (! $previous->canTransitionTo(CompanyStatus::Active)) {
                return false;
            }

            $locked->status = CompanyStatus::Active;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('company.reactivated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'from' => $previous->value,
                    'to' => CompanyStatus::Active->value,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Company reactivated');

            return true;
        });
    }
}
