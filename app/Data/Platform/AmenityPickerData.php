<?php

declare(strict_types=1);

namespace App\Data\Platform;

use App\Enums\Platform\AmenityType;
use App\Models\Platform\Amenity;
use Illuminate\Database\Eloquent\Collection;
use Spatie\LaravelData\Data;
use Spatie\TypeScriptTransformer\Attributes\TypeScript;

/**
 * What an amenity picker shows: the amenities that can be ticked, and the ids ticked now.
 * A retired amenity is in the list only while it is ticked, so staff can untick it.
 */
#[TypeScript]
final class AmenityPickerData extends Data
{
    /**
     * @param  list<AmenityData>  $amenities
     * @param  list<int>  $selected_ids
     */
    public function __construct(
        public array $amenities,
        public array $selected_ids,
    ) {}

    /**
     * @param  Collection<int, Amenity>  $selected  The amenities linked to the property or room type now.
     */
    public static function forType(AmenityType $type, Collection $selected): self
    {
        $selectedIds = array_values($selected->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all());

        $amenities = array_values(Amenity::query()
            ->with('category')
            ->ofType($type)
            ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $selectedIds))
            ->ordered()
            ->get()
            ->map(static fn (Amenity $amenity): AmenityData => AmenityData::fromAmenity($amenity))
            ->all());

        return new self(amenities: $amenities, selected_ids: $selectedIds);
    }
}
