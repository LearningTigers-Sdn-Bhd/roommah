<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Exceptions\ActionRefused;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class DeleteAmenityCategory
{
    /**
     * Delete a category with no amenities in it, retired ones included.
     */
    public function __invoke(User $admin, AmenityCategory $category): void
    {
        DB::transaction(function () use ($admin, $category): void {
            $locked = AmenityCategory::query()->lockForUpdate()->findOrFail($category->id);

            if ($locked->amenities()->exists()) {
                throw ActionRefused::because(
                    __(':name still has amenities. Move them to another category first.', ['name' => $locked->name]),
                    'amenity_category_not_empty',
                );
            }

            activity()
                ->performedOn($locked)
                ->causedBy($admin)
                ->event('amenity_category.deleted')
                ->withProperties(['name' => $locked->name, 'type' => $locked->type->value])
                ->log('Amenity category deleted');

            $locked->delete();
        });
    }
}
