<?php

declare(strict_types=1);

namespace App\Models\Guests;

use App\Models\Property\Property;
use Carbon\CarbonImmutable;
use Database\Factories\Guests\TagFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * A label a property puts on its guests. Names are unique per property, ignoring case.
 *
 * @property int $id
 * @property int $property_id
 * @property string $name
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Property $property
 */
#[Fillable(['name'])]
final class Tag extends Model
{
    /** @use HasFactory<TagFactory> */
    use HasFactory;

    /**
     * @return BelongsTo<Property, $this>
     */
    public function property(): BelongsTo
    {
        return $this->belongsTo(Property::class);
    }

    /**
     * @return BelongsToMany<Guest, $this>
     */
    public function guests(): BelongsToMany
    {
        return $this->belongsToMany(Guest::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'property_id' => 'integer',
        ];
    }
}
