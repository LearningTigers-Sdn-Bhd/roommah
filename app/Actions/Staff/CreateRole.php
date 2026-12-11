<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Activity;
use App\Models\Property\Property;
use App\Models\Staff\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreateRole
{
    public function __invoke(Property $property, User $actor, string $name): Role
    {
        $trimmed = trim($name);

        return DB::transaction(function () use ($property, $actor, $trimmed): Role {
            Property::query()->lockForUpdate()->findOrFail($property->id);

            $exists = Role::query()
                ->where('property_id', $property->id)
                ->whereRaw('lower(name) = lower(?)', [$trimmed])
                ->exists();

            if ($exists) {
                throw ActionRefused::because(
                    __('A role with that name already exists for this property.'),
                    'role_name_taken',
                );
            }

            $role = Role::query()->create([
                'property_id' => $property->id,
                'name' => $trimmed,
                'guard_name' => 'web',
            ]);

            activity()
                ->performedOn($role)
                ->causedBy($actor)
                ->event('role.created')
                ->withProperties(['name' => $trimmed])
                ->tap(function (Activity $activity) use ($property): void {
                    $activity->property_id = $property->id;
                })
                ->log('Role created');

            return $role;
        });
    }
}
