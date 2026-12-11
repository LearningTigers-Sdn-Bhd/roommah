<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\Amenity;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One amenity on the shared list. Needs the `category` relation loaded.
 */
#[TypeScript]
final class AmenityData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public AmenityType $type,
        public string $type_label,
        public int $category_id,
        public string $category,
        public bool $active,
    ) {}

    public static function fromAmenity(Amenity $amenity): self
    {
        return new self(
            id: $amenity->id,
            name: $amenity->name,
            type: $amenity->type,
            type_label: $amenity->type->label(),
            category_id: $amenity->amenity_category_id,
            category: $amenity->category->name,
            active: $amenity->active,
        );
    }
}
