<?php

declare(strict_types=1);

namespace App\Models\Transportation;

use App\Enums\Transportation\TransportMode;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Transportation\TransportVehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A boat or a van. One list serves both modes. Turn it off instead of deleting it.
 *
 * @property int $id
 * @property int $property_id
 * @property TransportMode $mode
 * @property string $name
 * @property string|null $registration
 * @property int|null $seats
 * @property bool $active
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
#[Fillable(['name', 'registration', 'seats', 'active'])]
final class TransportVehicle extends Model
{
    /** @use HasFactory<TransportVehicleFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'mode' => TransportMode::class,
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
}
