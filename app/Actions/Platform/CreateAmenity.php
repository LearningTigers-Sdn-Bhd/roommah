<?php

declare(strict_types=1);

namespace App\Actions\Platform;

use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CreateAmenity
{
    /**
     * Add an amenity at the end of the list. The type comes from its category. The name
     * must be free for that type, ignoring case.
     */
    public function __invoke(User $admin, string $name, AmenityCategory $category): Amenity
    {
        try {
            return DB::transaction(function () use ($admin, $name, $category): Amenity {
                $category = AmenityCategory::query()->lockForUpdate()->findOrFail($category->id);

                if (Amenity::query()
                    ->ofType($category->type)
                    ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
                    ->exists()) {
                    throw ValidationException::withMessages([
                        'name' => __('Another amenity of this type already uses this name. Use a different name.'),
                    ]);
                }

                $amenity = Amenity::query()->create([
                    'name' => $name,
                    'type' => $category->type,
                    'amenity_category_id' => $category->id,
                    'icon' => null,
                    'position' => ((int) Amenity::query()->max('position')) + 1,
                    'active' => true,
                ]);

                activity()
                    ->performedOn($amenity)
                    ->causedBy($admin)
                    ->event('amenity.created')
                    ->withProperties(['name' => $name, 'type' => $category->type->value, 'category' => $category->name])
                    ->log('Amenity added');

                return $amenity;
            });
        } catch (QueryException $exception) {
            throw $this->duplicateName($exception);
        }
    }

    private function duplicateName(QueryException $exception): QueryException|ValidationException
    {
        if ($exception->getCode() !== '23505') {
            return $exception;
        }

        return ValidationException::withMessages([
            'name' => __('Another amenity of this type already uses this name. Use a different name.'),
        ]);
    }
}
