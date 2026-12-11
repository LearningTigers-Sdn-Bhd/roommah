<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class UpdateAmenityCategory
{
    /**
     * Rename a category. Its type never changes, because its amenities have that type.
     */
    public function __invoke(User $admin, AmenityCategory $category, string $name): void
    {
        try {
            DB::transaction(function () use ($admin, $category, $name): void {
                $locked = AmenityCategory::query()->lockForUpdate()->findOrFail($category->id);

                if (AmenityCategory::query()
                    ->where('type', $locked->type->value)
                    ->whereKeyNot($locked->id)
                    ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'name' => __('Another category of this type already uses this name. Use a different name.'),
                    ]);
                }

                if ($locked->name === $name) {
                    return;
                }

                $before = $locked->name;
                $locked->update(['name' => $name]);

                activity()
                    ->performedOn($locked)
                    ->causedBy($admin)
                    ->event('amenity_category.updated')
                    ->withProperties(['from' => $before, 'to' => $name])
                    ->log('Amenity category renamed');
            });
        } catch (QueryException $exception) {
            if ($exception->getCode() !== '23505') {
                throw $exception;
            }

            throw ValidationException::withMessages([
                'name' => __('Another category of this type already uses this name. Use a different name.'),
            ]);
        }
    }
}
