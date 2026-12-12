<?php

declare(strict_types=1);

namespace App\Services\Reservations;

use App\Models\Property\Property;
use App\Models\Reservations\MarketSegment;

/**
 * Active market segments for a property.
 */
final class MarketSegments
{
    public function isAvailable(Property $property, int $segmentId): bool
    {
        return MarketSegment::query()
            ->where('property_id', $property->id)
            ->active()
            ->whereKey($segmentId)
            ->exists();
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    public function options(Property $property): array
    {
        return array_values(MarketSegment::query()
            ->where('property_id', $property->id)
            ->active()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (MarketSegment $segment): array => ['id' => $segment->id, 'name' => $segment->name])
            ->all());
    }
}
