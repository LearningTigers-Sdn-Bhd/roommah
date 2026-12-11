<?php

declare(strict_types=1);

namespace App\Models\Property;

use Carbon\CarbonImmutable;
use Database\Factories\Property\PropertyLicenceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property string $issuer
 * @property string $number
 * @property CarbonImmutable|null $expires_on
 * @property bool $show_on_documents
 * @property int $position
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable([
    'issuer',
    'number',
    'expires_on',
    'show_on_documents',
    'position',
])]
final class PropertyLicence extends Model
{
    /** @use HasFactory<PropertyLicenceFactory> */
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
            'expires_on' => 'immutable_date',
            'show_on_documents' => 'boolean',
            'position' => 'integer',
        ];
    }
}
