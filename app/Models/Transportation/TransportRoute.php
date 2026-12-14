<?php

declare(strict_types=1);

namespace App\Models\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Catalogues\ChargeItem;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Transportation\TransportRouteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Where guests travel between. A route is two-way: it serves both In and Out. Past legs keep reading a deleted route.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode
 * @property string $name
 * @property string $place
 * @property int|null $minutes
 * @property int|null $seats
 * @property int|null $per_person_charge_item_id
 * @property int|null $private_charge_item_id
 * @property int|null $default_vehicle_id
 * @property bool $active
 * @property CarbonImmutable|null $deleted_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'place', 'minutes', 'seats', 'per_person_charge_item_id', 'private_charge_item_id', 'default_vehicle_id', 'active'])]
final class TransportRoute extends Model
{
    /** @use HasFactory<TransportRouteFactory> */
    use HasFactory, SoftDeletes;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
            'minutes' => 'integer',
            'seats' => 'integer',
            'active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function perPersonChargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class, 'per_person_charge_item_id');
    }

    /**
     * @return BelongsTo<ChargeItem, $this>
     */
    public function privateChargeItem(): BelongsTo
    {
        return $this->belongsTo(ChargeItem::class, 'private_charge_item_id');
    }

    /**
     * @return BelongsTo<TransportVehicle, $this>
     */
    public function defaultVehicle(): BelongsTo
    {
        return $this->belongsTo(TransportVehicle::class, 'default_vehicle_id');
    }
}
