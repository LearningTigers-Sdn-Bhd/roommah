<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Exceptions\ActionRefused;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateAmenity
{
    /**
     * Change an amenity's name and category. Its type never changes, because properties
     * and room types already link to it, so its category must have the same type.
     */
    public function __invoke(User $admin, Amenity $amenity, string $name, AmenityCategory $category): void
    {
        try {
            DB::transaction(function () use ($admin, $amenity, $name, $category): void {
                $locked = Amenity::query()->with('category')->lockForUpdate()->findOrFail($amenity->id);
                $category = AmenityCategory::query()->lockForUpdate()->findOrFail($category->id);

                if ($category->type !== $locked->type) {
                    throw ActionRefused::because(
                        __('Choose a category of the same type as this amenity.'),
                        'amenity_category_type_mismatch',
                    );
                }

                if (Amenity::query()
                    ->ofType($locked->type)
                    ->whereKeyNot($locked->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'name' => __('Another amenity of this type already uses this name. Use a different name.'),
                    ]);
                }

                if ($locked->name === $name && $locked->amenity_category_id === $category->id) {
                    return;
                }

                $before = ['name' => $locked->name, 'category' => $locked->category->name];
                $locked->update(['name' => $name, 'amenity_category_id' => $category->id]);

                activity()
                    ->performedOn($locked)
                    ->causedBy($admin)
                    ->event('amenity.updated')
                    ->withProperties(['from' => $before, 'to' => ['name' => $name, 'category' => $category->name]])
                    ->log('Amenity changed');
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => __('Another amenity of this type already uses this name. Use a different name.'),
            ]);
        }
    }
}
