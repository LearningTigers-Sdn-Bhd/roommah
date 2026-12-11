<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\Amenity;
use App\Models\Platform\AmenityCategory;
use Illuminate\Database\Seeder;

final class AmenitySeeder extends Seeder
{
    /**
     * Seed the starting amenity list. Safe to run again: each row is matched on its type
     * and name ignoring case, and an existing row keeps the category, position and active
     * state an admin gave it. A category is only looked up for a new row, so a category an
     * admin renamed does not come back under its old name.
     */
    public function run(): void
    {
        /** @var list<array{name: string, type: string, category: string, icon: string|null}> $rows */
        $rows = json_decode(
            (string) file_get_contents(__DIR__.'/data/amenities.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );

        foreach ($rows as $index => $row) {
            $type = AmenityType::from($row['type']);

            if (Amenity::query()
                ->ofType($type)
                ->whereRaw('lower(name) = ?', [mb_strtolower($row['name'])])
                ->exists()) {
                continue;
            }

            $category = AmenityCategory::query()
                ->where('type', $type->value)
                ->whereRaw('lower(name) = ?', [mb_strtolower($row['category'])])
                ->first();

            $category ??= AmenityCategory::query()->create([
                'type' => $type,
                'name' => $row['category'],
                'position' => ((int) AmenityCategory::query()->max('position')) + 1,
            ]);

            Amenity::query()->create([
                'name' => $row['name'],
                'type' => $type->value,
                'amenity_category_id' => $category->id,
                'icon' => $row['icon'],
                'position' => $index + 1,
                'active' => true,
            ]);
        }
    }
}
