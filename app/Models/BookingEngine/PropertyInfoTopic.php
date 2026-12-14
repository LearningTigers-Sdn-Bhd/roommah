<?php

declare(strict_types=1);

namespace App\Models\BookingEngine;

use App\Models\Property\Property;
use Database\Factories\BookingEngine\PropertyInfoTopicFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An extra topic a property tells guests, such as house rules.
 *
 * @property int $id
 * @property int $property_id
 * @property string $title
 * @property string $body
 * @property int $position
 * @property bool $active
 */
#[Fillable(['title', 'body', 'position', 'active'])]
final class PropertyInfoTopic extends Model
{
    /** @use HasFactory<PropertyInfoTopicFactory> */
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
}
