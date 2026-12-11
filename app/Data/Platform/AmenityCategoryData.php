<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\AmenityCategory;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * One row of the admin Categories tab. Needs `amenities_count` loaded.
 */
#[TypeScript]
final class AmenityCategoryData extends Data
{
    public function __construct(
        public int $id,
        public string $name,
        public AmenityType $type,
        public int $amenities_count,
    ) {}

    public static function fromAmenityCategory(AmenityCategory $category): self
    {
        return new self(
            id: $category->id,
            name: $category->name,
            type: $category->type,
            amenities_count: (int) $category->getAttribute('amenities_count'),
        );
    }
}
