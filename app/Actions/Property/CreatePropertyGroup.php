<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class CreatePropertyGroup
{
    public function __invoke(User $admin, string $name): PropertyGroup
    {
        $trimmed = trim($name);

        return DB::transaction(function () use ($admin, $trimmed): PropertyGroup {
            if (PropertyGroup::query()->whereRaw('lower(name) = lower(?)', [$trimmed])->exists()) {
                throw ActionRefused::because(
                    __('A property group with that name already exists.'),
                    'property_group_name_taken',
                );
            }

            $group = PropertyGroup::query()->create(['name' => $trimmed]);

            activity()
                ->performedOn($group)
                ->causedBy($admin)
                ->event('property-group.created')
                ->withProperties(['name' => $group->name])
                ->log('Property group created');

            return $group;
        });
    }
}
