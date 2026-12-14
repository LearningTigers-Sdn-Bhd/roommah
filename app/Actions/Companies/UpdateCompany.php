<?php

declare(strict_types=1);

namespace App\Actions\Companies;

use App\Enums\Companies\CompanyStatus;
use App\Models\Companies\Company;
use App\Models\Platform\Activity;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves the company fields and logs the old and new value of each changed field.
 */
final class UpdateCompany
{
    public function __construct(private CreateCompany $createCompany) {}

    /**
     * @param  array<string, mixed>  $attributes  Validated company fields.
     */
    public function __invoke(User $actor, Company $company, array $attributes): void
    {
        DB::transaction(function () use ($actor, $company, $attributes): void {
            $locked = Company::query()->where('property_id', $company->property_id)->lockForUpdate()->findOrFail($company->id);
            $locked->fill($attributes);

            if ($locked->status === CompanyStatus::Suspended && $locked->isDirty('portal_cancel_cutoff_days')) {
                throw ValidationException::withMessages([
                    'portal_cancel_cutoff_days' => __('This company is suspended. Reactivate it before changing its portal settings.'),
                ]);
            }

            $changed = array_keys($locked->getDirty());

            if ($changed === []) {
                return;
            }

            $old = array_intersect_key($locked->getRawOriginal(), array_flip($changed));
            $this->createCompany->save($locked);

            activity()
                ->performedOn($locked)
                ->causedBy($actor)
                ->event('company.updated')
                ->withProperties([
                    'property_id' => $locked->property_id,
                    'old' => $old,
                    'attributes' => array_intersect_key($locked->getAttributes(), array_flip($changed)),
                ])
                ->tap(static function (Activity $activity) use ($locked): void {
                    $activity->property_id = $locked->property_id;
                })
                ->log('Company updated');
        });
    }
}
