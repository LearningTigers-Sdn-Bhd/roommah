<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Suspends a company so it cannot be picked on a new booking. Existing records and balances stay.
 * Returns false when it is already suspended.
 */
final class SuspendCompany
{
    public function __invoke(User $actor, Company $company): bool
    {
        return DB::transaction(function () use ($actor, $company): bool {
            $locked = Company::query()->where('property_id', $company->property_id)->lockForUpdate()->findOrFail($company->id);
            $previous = $locked->status;

            if (! $previous->canTransitionTo(CompanyStatus::Suspended)) {
                return false;
            }

            $locked->status = CompanyStatus::Suspended;
            $locked->save();

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('company.suspended')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'from' => $previous->value,
                    'to' => CompanyStatus::Suspended->value,
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Company suspended');

            return true;
        });
    }
}
