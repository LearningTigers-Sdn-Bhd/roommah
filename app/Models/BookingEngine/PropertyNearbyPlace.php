<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\BookingEngine\PropertyNearbyPlaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A registry place on one property's site, with its own name, description, order and switch.
 *
 * @property int $id
 * @property int $property_id
 * @property int $nearby_place_id
 * @property string|null $display_name
 * @property string|null $description
 * @property int $position
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['nearby_place_id', 'display_name', 'description', 'position', 'active'])]
final class PropertyNearbyPlace extends Model
{
    /** @use HasFactory<PropertyNearbyPlaceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<NearbyPlace, $this>
     */
    public function place(): BelongsTo
    {
        return $this->belongsTo(NearbyPlace::class, 'nearby_place_id');
    }
}
