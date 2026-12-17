<?php

declare(strict_types=1);

namespace App\Actions\Property;

use App\Exceptions\ActionRefused;
use App\Models\Property\PropertyGroup;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeletePropertyGroup
{
    public function __invoke(User $admin, PropertyGroup $group): void
    {
        DB::transaction(function () use ($admin, $group): void {
            // The row lock also holds back a property being added at the same moment.
            $locked = PropertyGroup::query()->lockForUpdate()->findOrFail($group->id);

            if ($locked->properties()->exists()) {
                throw ActionRefused::because(__('Remove its properties before deleting this group.'), 'property_group_not_empty');
            }

            activity()->performedOn($locked)->causedBy($admin)->event('property-group.deleted')
                ->withProperties(['name' => $locked->name])->log('Property group deleted');

            $locked->delete();
        });
    }
}
