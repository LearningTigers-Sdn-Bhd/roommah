<?php

declare(strict_types=1);

namespace App\Models\BusinessDates;

use App\Enums\BusinessDates\DocumentType;
use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $property_id
 * @property DocumentType $type
 * @property int $year
 * @property int $last_number
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable(['property_id', 'type', 'year', 'last_number'])]
final class DocumentSequence extends Model
{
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
            'type' => DocumentType::class,
            'year' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
