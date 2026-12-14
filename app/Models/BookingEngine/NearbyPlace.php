<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Enums\BookingEngine\NearbyPlaceStatus;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\BookingEngine\NearbyPlaceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * A place near properties, shared through the registry so an admin reviews it once.
 *
 * @property int $id
 * @property string $name
 * @property string $latitude
 * @property string $longitude
 * @property string $google_maps_url
 * @property string $fingerprint
 * @property NearbyPlaceStatus $status
 * @property int|null $created_by_property_id
 * @property-read Pivot $pivot
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'latitude', 'longitude', 'google_maps_url', 'fingerprint', 'status', 'created_by_property_id'])]
final class NearbyPlace extends Model
{
    /** @use HasFactory<NearbyPlaceFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['status' => NearbyPlaceStatus::class];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function createdByProperty(): BelongsTo
    {
        return $this->belongsTo(Property::class, 'created_by_property_id');
    }

    /**
     * @return BelongsToMany<Property, $this>
     */
    public function properties(): BelongsToMany
    {
        return $this->belongsToMany(Property::class, 'property_nearby_places')
            ->withPivot(['display_name', 'description', 'position', 'active'])
            ->withTimestamps();
    }

    /**
     * @param  Builder<$this>  $query
     */
    public function scopeApproved(Builder $query): void
    {
        $query->where('status', NearbyPlaceStatus::Approved->value);
    }

    /**
     * The name a property shows: its own override, then the shared name.
     */
    public function nameFor(?string $displayName): string
    {
        return filled($displayName) ? (string) $displayName : $this->name;
    }
}
