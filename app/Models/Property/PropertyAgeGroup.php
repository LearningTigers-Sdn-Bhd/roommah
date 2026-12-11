<?php

declare(strict_types=1);

namespace App\Models\Property;

use Carbon\CarbonImmutable;
use Database\Factories\Property\PropertyAgeGroupFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property string $label
 * @property int $min_age
 * @property int $max_age
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable([
    'label',
    'min_age',
    'max_age',
])]
final class PropertyAgeGroup extends Model
{
    /** @use HasFactory<PropertyAgeGroupFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
            'min_age' => 'integer',
            'max_age' => 'integer',
        ];
    }
}
