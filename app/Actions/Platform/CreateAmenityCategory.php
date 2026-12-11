<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateAmenityCategory
{
    /**
     * Add a category at the end of the list. Its name must be free for the type.
     */
    public function __invoke(User $admin, string $name, AmenityType $type): AmenityCategory
    {
        try {
            return DB::transaction(function () use ($admin, $name, $type): AmenityCategory {
                if (AmenityCategory::query()
                    ->where('type', $type->value)
                    ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'name' => __('Another category of this type already uses this name. Use a different name.'),
                    ]);
                }

                $category = AmenityCategory::query()->create([
                    'name' => $name,
                    'type' => $type,
                    'position' => ((int) AmenityCategory::query()->max('position')) + 1,
                ]);

                activity()
                    ->performedOn($category)
                    ->causedBy($admin)
                    ->event('amenity_category.created')
                    ->withProperties(['name' => $name, 'type' => $type->value])
                    ->log('Amenity category added');

                return $category;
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
