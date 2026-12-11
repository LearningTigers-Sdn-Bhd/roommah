<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class RenamePropertyGroup
{
    public function __invoke(User $admin, PropertyGroup $group, string $name): PropertyGroup
    {
        $trimmed = trim($name);

        return DB::transaction(function () use ($admin, $group, $trimmed): PropertyGroup {
            $locked = PropertyGroup::query()->lockForUpdate()->findOrFail($group->id);

            if ($locked->name === $trimmed) {
                return $locked;
            }

            $exists = PropertyGroup::query()
                ->whereKeyNot($locked->id)
                ->whereRaw('lower(name) = lower(?)', [$trimmed])
                ->exists();

            if ($exists) {
                throw ActionRefused::because(
                    __('A property group with that name already exists.'),
                    'property_group_name_taken',
                );
            }

            $old = $locked->name;
            $locked->update(['name' => $trimmed]);

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event('property-group.renamed')
                ->withProperties(['old' => $old, 'new' => $locked->name])
                ->log('Property group renamed');

            return $locked->refresh();
        });
    }
}
